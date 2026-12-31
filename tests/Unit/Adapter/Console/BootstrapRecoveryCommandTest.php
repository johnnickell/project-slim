<?php

declare(strict_types=1);

namespace Tests\Unit\Adapter\Console;

use App\Adapter\Console\BootstrapRecoveryCommand;
use DateTimeImmutable;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\ActivationDeliveryId;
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
     * Rejects an invalid ID before reading or writing account state
     */
    public function testInvalidIdDoesNotTouchAccountState(): void
    {
        $commands = $this->createMock(SynchronousCommandBus::class);
        $commands->expects(self::never())->method('execute');
        $queries = $this->createMock(QueryBus::class);
        $queries->expects(self::never())->method('fetch');
        $command = new BootstrapRecoveryCommand('status', $commands, $queries, SystemId::generate());
        $output = new BufferedOutput();

        self::assertSame(2, $command->run(new ArgvInput(['./bin/console', 'bad-id']), $output));
        self::assertStringStartsWith('Use valid User and delivery IDs', $output->fetch());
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
        $deliveryId = ActivationDeliveryId::generate();
        $at = new DateTimeImmutable('2030-01-01T01:00:00Z');
        $email = EmailAddress::fromString('fixture@example.test');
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

        $command = new BootstrapRecoveryCommand($operation, $commands, $queries, SystemId::generate());
        $arguments = ['./bin/console', $userId->toString()];
        if ($operation !== 'status') {
            $arguments[] = ($match ? $deliveryId : ActivationDeliveryId::generate())->toString();
        }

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
        yield 'stale generation' => ['deliver', null, true, false, null, 1, 'Recovery refused.'];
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
