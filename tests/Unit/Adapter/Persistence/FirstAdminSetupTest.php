<?php

declare(strict_types=1);

namespace Tests\Unit\Adapter\Persistence;

use App\Adapter\Persistence\Account\AccountRow;
use App\Adapter\Persistence\Account\RandomActivationCredential;
use App\Adapter\Persistence\Account\SodiumInvitationCipher;
use App\Adapter\Persistence\Account\PostgresAccountUnitOfWork;
use App\Adapter\Persistence\Account\PostgresActivationGrants;
use App\Adapter\Persistence\Account\PostgresFirstAdminClaim;
use App\Adapter\Persistence\Account\PostgresFirstAdminRole;
use App\Adapter\Persistence\Account\PostgresRefreshSessions;
use App\Adapter\Persistence\Account\PostgresUsers;
use App\Adapter\Persistence\Account\StoredActivationGrant;
use App\Application\Account\InviteFirstAdmin;
use ArrayIterator;
use Closure;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Fight\AccessControl\Application\AccessControl\Timing\Service\Clock;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\ActivationCredential;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\ActivationGrant;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\ActivationOrigin;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\Command\DeliverUserInvitation;
use Fight\AccessControl\Domain\AccessControl\CredentialDelivery\CredentialDeliveryClaimToken;
use Fight\AccessControl\Domain\AccessControl\CredentialDelivery\CredentialDeliveryFailure;
use Fight\AccessControl\Domain\AccessControl\CredentialDelivery\CredentialDeliveryStatus;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\Common\Application\Error\Exception\StateConflict;
use Fight\Common\Application\Messaging\Command\CommandBus;
use Fight\Common\Domain\Value\Internet\EmailAddress;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Class FirstAdminSetupTest
 */
final class FirstAdminSetupTest extends TestCase
{
    private const string NOW = '2030-01-01T00:00:00.000000Z';
    private const string EMAIL = 'first-admin@example.test';

    /**
     * Commits the singleton and durable delivery together before dispatch, then reports the stored outcome
     */
    #[DataProvider('dispatchOutcomes')]
    public function testDeliveryUsesCommittedState(string $outcome): void
    {
        $connection = $this->createMock(Connection::class);
        $active = false;
        $fenced = false;
        $committed = false;
        $records = [];
        $connection->method('isTransactionActive')->willReturnCallback(static function () use (&$active): bool {
            return $active;
        });
        $connection->method('transactional')->willReturnCallback(
            static function (Closure $write) use ($connection, &$active, &$committed): mixed {
                $active = true;
                try {
                    $result = $write($connection);
                    $committed = true;

                    return $result;
                } finally {
                    $active = false;
                }
            }
        );
        $connection->method('executeStatement')
            ->willReturnCallback(static function (string $sql) use (&$active, &$fenced): int {
                if (str_starts_with($sql, 'LOCK TABLE account_write_fence')) {
                    $fenced = $active;
                }

                return 0;
            });
        $connection->method('fetchOne')->willReturnCallback(static function (string $sql) use (&$fenced, $outcome): int|false {
            self::assertTrue($fenced);

            return $outcome === 'collision' && str_starts_with($sql, 'SELECT 1 FROM account_activation_grant') ? 1 : false;
        });
        $connection->method('fetchAssociative')->willReturnCallback(
            static function (string $sql) use (&$records, $outcome): array|false {
                return match (true) {
                    str_contains($sql, 'FROM account_role') => $outcome === 'role missing' ? false : ($records['account_role'] ?? false),
                    str_contains($sql, 'WHERE delivery_id =') => $records['account_activation_grant'],
                    default => false
                };
            }
        );
        $writes = match ($outcome) {
            'role missing' => 1,
            'collision' => 2,
            default => 4
        };
        $connection->expects(self::exactly($writes))->method('insert')->willReturnCallback(
            static function (string $table, array $record) use (&$records, &$active): int {
                self::assertTrue($active);
                $records[$table] = $record;

                return 1;
            }
        );
        $connection->method('iterateAssociative')->willReturnCallback(
            static function () use (&$records): ArrayIterator {
                return new ArrayIterator([$records['account_activation_grant']]);
            }
        );
        $commands = $this->createMock(CommandBus::class);
        $commands->expects($writes === 4 ? self::once() : self::never())->method('execute')->willReturnCallback(
            static function (DeliverUserInvitation $command) use (&$records, &$committed, &$active, $outcome): void {
                self::assertTrue($committed && !$active);
                $row = $records['account_activation_grant'];
                self::assertSame($row['user_id'], $command->getUserId()->toString());
                self::assertSame($row['delivery_id'], $command->getActivationDeliveryId()->toString());
                self::assertSame(['singleton' => 1, 'user_id' => $row['user_id']], $records['account_first_admin']);
                self::assertSame($records['account_role']['id'], $records['account_user']['role_id']);
                self::assertSame(self::EMAIL, $records['account_user']['canonical_email']);
                $grant = StoredActivationGrant::hydrate(new AccountRow($row));
                $at = new DateTimeImmutable(self::NOW);
                self::assertEquals($at->modify('+7 days'), $grant->getExpiresAt());
                $token = CredentialDeliveryClaimToken::generate();
                $claimed = $grant->claimDelivery($token, $at, $at->modify('+1 minute'));
                $records['account_activation_grant'] = StoredActivationGrant::row($outcome === 'delivered'
                    ? $claimed->confirmDelivery($token, $at)
                    : $claimed->failDelivery($token, $at, CredentialDeliveryFailure::RETRYABLE_PROVIDER));
            }
        );

        try {
            $status = $this->service($connection, $commands)->invite(EmailAddress::fromString(self::EMAIL));
        } catch (LogicException $exception) {
            self::assertSame(match ($outcome) {
                'role missing' => 'First administrator Role could not be assigned.',
                'collision' => 'First administrator grant could not be persisted.',
                default => throw $exception
            }, $exception->getMessage());
            self::assertFalse($committed);
            self::assertArrayNotHasKey('account_first_admin', $records);

            return;
        }

        self::assertSame($outcome === 'delivered' ? CredentialDeliveryStatus::DELIVERED : CredentialDeliveryStatus::RETRY_PENDING, $status);
    }

    /**
     * Supplies successful, retryable and aborted bootstrap outcomes
     *
     * @return iterable<string, array{string}>
     */
    public static function dispatchOutcomes(): iterable
    {
        yield 'delivery confirmed after commit' => ['delivered'];
        yield 'failed delivery is still pending retry' => ['retryable'];
        yield 'grant conflict prevents commit and delivery' => ['collision'];
        yield 'missing persisted Role aborts before user and grant writes' => ['role missing'];
    }

    /**
     * Refuses nested writers before any admission read or delivery
     */
    public function testBootstrapRequiresTheOuterTransaction(): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->method('isTransactionActive')->willReturn(true);
        $connection->expects(self::never())->method('fetchOne');
        $commands = $this->createMock(CommandBus::class);
        $commands->expects(self::never())->method('execute');
        $this->expectExceptionMessage('The account unit of work must own the outer transaction.');
        $this->expectException(LogicException::class);

        $this->service($connection, $commands)->invite(EmailAddress::fromString(self::EMAIL));
    }

    /**
     * Does not issue new state or send mail when an existing claim cannot be used or is no longer due
     */
    #[DataProvider('priorStates')]
    public function testExistingClaimIsNeverReissued(string $state, ?string $failure): void
    {
        $id = UserId::fromString('2a000000-0000-4000-8000-000000000001');
        $now = new DateTimeImmutable(self::NOW);
        $grant = ActivationGrant::issue(
            ActivationOrigin::PRIVATE_INVITATION,
            $id,
            ActivationCredential::fromString(str_repeat('a', 64)),
            $now,
            $now->modify('+1 day'),
            EmailAddress::fromString(self::EMAIL),
            'synthetic material'
        );
        $row = StoredActivationGrant::row($grant->revoke($now));
        $connection = $this->createMock(Connection::class);
        $connection->method('transactional')->willReturnCallback(static fn (Closure $write): mixed => $write($connection));
        $connection->method('fetchOne')->willReturn($id->toString());
        $connection->method('fetchAssociative')->willReturnCallback(
            static function (string $sql) use ($state, $id, $row): array|false {
                if (str_contains($sql, 'FROM account_user')) {
                    return $state === 'missing user' ? false : [
                        'id' => $id->toString(),
                        'email' => $state === 'other email' ? 'other@example.test' : self::EMAIL,
                        'state' => 'pending_activation', 'password_hash' => null,
                        'role_id' => '2a000000-0000-4000-8000-000000000002',
                        'created_at' => self::NOW, 'updated_at' => self::NOW,
                        'authentication_version' => 1, 'authentication_revision' => 0,
                        'assignment_revision' => 1, 'canonical_email_revision' => 0
                    ];
                }

                return match (true) {
                    $state === 'missing grant' => false,
                    $state === 'missing outcome' && str_contains($sql, 'WHERE delivery_id =') => false,
                    default => $row
                };
            }
        );
        $connection->method('iterateAssociative')->willReturn(new ArrayIterator());
        $connection->expects(self::never())->method('insert');
        $commands = $this->createMock(CommandBus::class);
        $commands->expects(self::never())->method('execute');
        if ($failure !== null) {
            $this->expectException($failure);
        }

        $status = $this->service($connection, $commands)->invite(EmailAddress::fromString(self::EMAIL));

        self::assertSame(CredentialDeliveryStatus::INVALIDATED, $status);
    }

    /**
     * Supplies prior bootstrap state and expected failure types
     *
     * @return iterable<string, array{string, class-string<\Throwable>|null}>
     */
    public static function priorStates(): iterable
    {
        yield 'claimed by another address' => ['other email', StateConflict::class];
        yield 'claim references missing user' => ['missing user', StateConflict::class];
        yield 'no durable grant' => ['missing grant', LogicException::class];
        yield 'no delivery outcome on reread' => ['missing outcome', LogicException::class];
        yield 'terminal delivery' => ['terminal', null];
    }

    /**
     * Uses the same DBAL connection across the owned transaction and repositories
     */
    private function service(Connection $connection, CommandBus $commands): InviteFirstAdmin
    {
        $clock = $this->createStub(Clock::class);
        $clock->method('now')->willReturn(new DateTimeImmutable(self::NOW));
        $roles = new PostgresFirstAdminRole($connection);

        return new InviteFirstAdmin(
            new PostgresFirstAdminClaim($connection),
            new PostgresAccountUnitOfWork($connection),
            new PostgresUsers($connection, $roles, new PostgresRefreshSessions($connection)),
            $roles,
            new PostgresActivationGrants($connection),
            new RandomActivationCredential(),
            new SodiumInvitationCipher(str_repeat('k', 32)),
            $clock,
            $commands
        );
    }
}
