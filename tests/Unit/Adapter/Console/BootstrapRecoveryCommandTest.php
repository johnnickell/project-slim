<?php

declare(strict_types=1);

namespace Tests\Unit\Adapter\Console;

use App\Adapter\Console\BootstrapRecoveryCommand;
use DateTimeImmutable;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\ActivationCredential;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\ActivationDeliveryId;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\ActivationGrant;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\ActivationGrantRepository;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\ActivationOrigin;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\Command\DeliverUserInvitation;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\Command\ResendInvitationDelivery;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\Command\RetryInvitationDelivery;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\Query\FindInvitationDeliveryStatus;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\Query\InvitationDeliveryStatusView;
use Fight\AccessControl\Domain\AccessControl\Audit\SystemId;
use Fight\AccessControl\Domain\AccessControl\CredentialDelivery\CredentialDeliveryStatus;
use Fight\AccessControl\Domain\AccessControl\User\Query\GetUserById;
use Fight\AccessControl\Domain\AccessControl\User\Query\UserView;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\AccessControl\Domain\AccessControl\User\UserState;
use Fight\Common\Application\Error\Exception\StateConflict;
use Fight\Common\Application\Messaging\Command\SynchronousCommandBus;
use Fight\Common\Application\Messaging\Query\QueryBus;
use Fight\Common\Domain\Value\Internet\EmailAddress;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Console\Input\ArgvInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Throwable;

/**
 * Class BootstrapRecoveryCommandTest
 */
final class BootstrapRecoveryCommandTest extends TestCase
{
    /**
     * Rejects invalid input before reading or writing account state
     *
     * @phpstan-param 'invitation'|'deliver' $entry
     * @phpstan-param list<string> $arguments
     */
    #[DataProvider('invalidInputs')]
    public function testInvalidInputDoesNotTouchAccountState(string $entry, array $arguments, string $guidance): void
    {
        $commands = $this->createMock(SynchronousCommandBus::class);
        $commands->expects(self::never())->method('execute');
        $queries = $this->createMock(QueryBus::class);
        $queries->expects(self::never())->method('fetch');
        $grants = $this->createMock(ActivationGrantRepository::class);
        $grants->expects(self::never())->method('getByDeliveryId');
        $command = new BootstrapRecoveryCommand(
            $entry,
            $commands,
            $queries,
            static fn (): ActivationGrantRepository => $grants,
            SystemId::generate()
        );
        $output = new BufferedOutput();

        self::assertSame(2, $command->run(new ArgvInput(['./bin/console', ...$arguments]), $output));
        self::assertStringContainsString($guidance, $output->fetch());
    }

    /**
     * Supplies invalid IDs and incomplete or unsupported console syntax
     *
     * @return iterable<string, array{'invitation'|'deliver', list<string>, string}>
     */
    public static function invalidInputs(): iterable
    {
        $user = UserId::generate()->toString();
        $delivery = ActivationDeliveryId::generate()->toString();
        yield 'invalid User ID' => ['invitation', ['bad-id'], 'Use valid User and delivery IDs'];
        yield 'invalid delivery ID' => ['deliver', ['bad-id', '--confirm'], 'Use valid User and delivery IDs'];
        yield 'unconfirmed direct delivery' => ['deliver', [$delivery], 'require a delivery ID and --confirm'];
        yield 'unconfirmed retry' => ['invitation', [$user, 'retry', $delivery], 'require a delivery ID and --confirm'];
        yield 'missing delivery ID' => ['invitation', [$user, 'resend', '--confirm'], 'require a delivery ID'];
        yield 'unsupported verb' => ['invitation', [$user, 'deliver', $delivery, '--confirm'], 'command help'];
        yield 'inspection with confirmation' => ['invitation', [$user, '--confirm'], 'command help'];
    }

    /**
     * Dispatches only the requested generation after checking the current User and invitation
     *
     * @phpstan-param 'status'|'deliver'|'retry'|'resend' $operation
     * @phpstan-param class-string|null $commandType
     */
    #[DataProvider('recoveryResults')]
    public function testRecoveryUsesExactCurrentInvitation(
        string $operation,
        ?string $commandType,
        bool $marked,
        bool $match,
        ?Throwable $failure,
        int $exit,
        string $message
    ): void {
        $userId = UserId::generate();
        $at = new DateTimeImmutable('2030-01-01T01:00:00Z');
        $email = EmailAddress::fromString('fixture@example.test');
        $grant = ActivationGrant::issue(
            ActivationOrigin::PRIVATE_INVITATION,
            $userId,
            ActivationCredential::fromString(str_repeat('a', 64)),
            $at,
            $at->modify('+1 day'),
            $email,
            'synthetic encrypted material',
            $marked
        );
        $deliveryId = $grant->getDelivery()->getId();
        $requested = $match ? $deliveryId : ActivationDeliveryId::generate();
        $user = new UserView($userId, $email, UserState::PENDING_ACTIVATION, [], $at, $at);
        $invitation = new InvitationDeliveryStatusView(
            $userId,
            CredentialDeliveryStatus::PENDING,
            $at,
            $deliveryId,
            ActivationOrigin::PRIVATE_INVITATION,
            $marked
        );
        $queries = $this->createStub(QueryBus::class);
        $queries->method('fetch')->willReturnCallback(
            static fn (GetUserById|FindInvitationDeliveryStatus $query): object => match (true) {
                $query instanceof GetUserById => $user,
                default => $invitation
            }
        );
        $commands = $this->createMock(SynchronousCommandBus::class);
        $expectation = $commands->expects($commandType === null ? self::never() : self::once())->method('execute');
        if ($commandType !== null) {
            $expectation->willReturnCallback(static function (
                DeliverUserInvitation|RetryInvitationDelivery|ResendInvitationDelivery $command
            ) use (
                $commandType,
                $userId,
                $deliveryId,
                $failure
            ): void {
                self::assertInstanceOf($commandType, $command);
                self::assertTrue($command->getUserId()->equals($userId));
                $target = match (true) {
                    $command instanceof DeliverUserInvitation => $command->getActivationDeliveryId(),
                    default => $command->getExpectedActivationDeliveryId()
                };
                self::assertTrue($target?->equals($deliveryId));
                if ($failure !== null) {
                    throw $failure;
                }
            });
        }

        $grants = $this->createMock(ActivationGrantRepository::class);
        $lookup = $grants->expects($operation === 'deliver' ? self::once() : self::never())->method('getByDeliveryId');
        if ($operation === 'deliver') {
            $lookup->with($requested)->willReturn($match ? $grant : null);
        }
        $entry = $operation === 'deliver' ? 'deliver' : 'invitation';
        $command = new BootstrapRecoveryCommand(
            $entry,
            $commands,
            $queries,
            static fn (): ActivationGrantRepository => $grants,
            SystemId::generate()
        );
        $arguments = match ($operation) {
            'status' => ['./bin/console', $userId->toString()],
            'deliver' => ['./bin/console', $requested->toString(), '--confirm'],
            default => ['./bin/console', $userId->toString(), $operation, $requested->toString(), '--confirm']
        };

        $output = new BufferedOutput();
        self::assertSame($exit, $command->run(new ArgvInput($arguments), $output));
        $text = $output->fetch();
        self::assertStringContainsString($message, $text);
        self::assertStringNotContainsString('fixture@example.test', $text);
    }

    /**
     * Supplies normal recovery, refusal and uncertainty outcomes
     *
     * @return iterable<string, array{
     *     'status'|'deliver'|'retry'|'resend', class-string|null, bool, bool, ?Throwable, int, string
     * }>
     */
    public static function recoveryResults(): iterable
    {
        yield 'status' => ['status', null, true, true, null, 0, 'Delivery status: pending'];
        yield 'ordinary invitation' => ['status', null, false, true, null, 1, 'Absence does not prove rollback.'];
        yield 'stale generation' => ['retry', null, true, false, null, 1, 'Recovery refused.'];
        yield 'unknown delivery' => ['deliver', null, true, false, null, 1, 'Absence does not prove rollback.'];
        yield 'non-bootstrap delivery' => ['deliver', null, false, true, null, 1, 'No current bootstrap invitation'];
        yield 'deliver' => ['deliver', DeliverUserInvitation::class, true, true, null, 0, 'not proof of delivery'];
        yield 'retry' => ['retry', RetryInvitationDelivery::class, true, true, null, 0, 'not proof of delivery'];
        yield 'resend' => ['resend', ResendInvitationDelivery::class, true, true, null, 0, 'not proof of delivery'];
        yield 'refusal' => [
            'retry', RetryInvitationDelivery::class, true, true, new StateConflict(), 1, 'Recovery refused'
        ];
        yield 'uncertain' => [
            'resend', ResendInvitationDelivery::class, true, true, new RuntimeException(), 1, 'Could not confirm'
        ];
    }
}
