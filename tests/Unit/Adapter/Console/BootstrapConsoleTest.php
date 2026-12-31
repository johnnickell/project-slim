<?php

declare(strict_types=1);

namespace Tests\Unit\Adapter\Console;

use App\Adapter\Console\BootstrapConsole;
use DateTimeImmutable;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\ActivationDeliveryId;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\ActivationOrigin;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\Command\DeliverUserInvitation;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\Command\ResendInvitationDelivery;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\Command\RetryInvitationDelivery;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\Query\FindInvitationDeliveryStatus;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\Query\InvitationDeliveryStatusView;
use Fight\AccessControl\Domain\AccessControl\Audit\SystemId;
use Fight\AccessControl\Domain\AccessControl\Bootstrap\Command\BootstrapSuperAdmin;
use Fight\AccessControl\Domain\AccessControl\Bootstrap\Exception\BootstrapCommitUncertainException;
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
use Throwable;

/**
 * Class BootstrapConsoleTest
 */
final class BootstrapConsoleTest extends TestCase
{
    /**
     * Retains the same attempt ID and reports only an outcome supported by dispatch
     */
    #[DataProvider('setupResults')]
    public function testConfirmedSetupReportsItsSafeOutcome(string $result, int $status, string $message): void
    {
        $actor = SystemId::generate();
        $output = [];
        $address = 'bootstrap-fixture@example.test';
        $commands = $this->createMock(SynchronousCommandBus::class);
        $commands->expects(self::once())->method('execute')->willReturnCallback(
            static function (BootstrapSuperAdmin $command) use ($actor, &$output, $result): void {
                self::assertTrue($command->getSystemId()->equals($actor));
                self::assertSame(['Bootstrap User ID: '.$command->getUserId()->toString()], $output);
                if ($result === 'uncertain') {
                    throw new BootstrapCommitUncertainException($command->getUserId());
                }

                if ($result === 'refused') {
                    throw new StateConflict('Internal fixture diagnostic.');
                }
            }
        );
        $console = new BootstrapConsole($commands, $this->createStub(QueryBus::class), $actor);

        $exit = $console->run(
            ['access:bootstrap:admin', '--confirm', $address],
            static function (string $line) use (&$output): void {
                $output[] = $line;
            }
        );

        self::assertSame($status, $exit);
        self::assertSame($message, $output[1]);
        self::assertStringNotContainsString($address, implode("\n", $output));
    }

    /**
     * Supplies controlled synchronous command outcomes
     *
     * @return iterable<string, array{string, int, string}>
     */
    public static function setupResults(): iterable
    {
        yield 'committed' => ['ok', 0, 'Pending Super Admin prepared. Delivery is handled separately.'];
        yield 'refused' => [
            'refused', 1, 'Super Admin bootstrap refused. Check installation eligibility and the managed catalog.'
        ];
        yield 'uncertain' => ['uncertain', 1, 'Bootstrap may have committed. Inspect this attempt before retrying.'];
    }

    /**
     * Rejects malformed local commands before accessing account data
     *
     * @phpstan-param list<string> $arguments
     */
    #[DataProvider('invalidArguments')]
    public function testInvalidInputDoesNotTouchAccountState(array $arguments, string $message): void
    {
        $commands = $this->createMock(SynchronousCommandBus::class);
        $commands->expects(self::never())->method('execute');
        $queries = $this->createMock(QueryBus::class);
        $queries->expects(self::never())->method('fetch');
        $console = new BootstrapConsole($commands, $queries, SystemId::generate());
        $output = [];

        self::assertSame(2, $console->run($arguments, static function (string $line) use (&$output): void {
            $output[] = $line;
        }));
        self::assertStringStartsWith($message, $output[0]);
    }

    /**
     * Supplies invalid input and the safe operator guidance
     *
     * @return iterable<string, array{list<string>, string}>
     */
    public static function invalidArguments(): iterable
    {
        yield 'missing confirmation' => [
            ['access:bootstrap:admin', 'fixture@example.test'], 'Super Admin bootstrap requires'
        ];
        yield 'unknown command' => [['bootstrap-other'], 'Usage:'];
        yield 'bad ID' => [['access:bootstrap:status', 'bad-id'], 'Use valid User and delivery IDs'];
        yield 'bad email' => [['access:bootstrap:admin', '--confirm', 'bad-email'], 'Enter a valid mailbox address.'];
    }

    /**
     * Dispatches only the requested generation after checking the current User and invitation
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

        $console = new BootstrapConsole($commands, $queries, SystemId::generate());
        $arguments = ['access:bootstrap:'.$operation, $userId->toString()];
        if ($operation !== 'status') {
            $arguments[] = ($match ? $deliveryId : ActivationDeliveryId::generate())->toString();
        }

        $output = [];
        self::assertSame($exit, $console->run($arguments, static function (string $line) use (&$output): void {
            $output[] = $line;
        }));
        self::assertStringContainsString($message, implode("\n", $output));
        self::assertStringNotContainsString('fixture@example.test', implode("\n", $output));
    }

    /**
     * Supplies normal recovery, refusal and uncertainty outcomes
     *
     * @return iterable<string, array{string, ?string, bool, bool, ?Throwable, int, string}>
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
