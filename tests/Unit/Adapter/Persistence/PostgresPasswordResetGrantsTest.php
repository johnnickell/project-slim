<?php

declare(strict_types=1);

namespace Tests\Unit\Adapter\Persistence;

use App\Adapter\Persistence\Account\PostgresPasswordResetGrants;
use App\Adapter\Persistence\Account\StoredPasswordResetGrant;
use Closure;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Fight\AccessControl\Domain\AccessControl\CredentialDelivery\CredentialDeliveryClaimToken;
use Fight\AccessControl\Domain\AccessControl\CredentialDelivery\CredentialDeliveryFailure;
use Fight\AccessControl\Domain\AccessControl\PasswordResetGrant\PasswordResetCredential;
use Fight\AccessControl\Domain\AccessControl\PasswordResetGrant\PasswordResetGrant;
use Fight\AccessControl\Domain\AccessControl\User\RecoveryAuthority;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\Common\Domain\Value\Internet\EmailAddress;
use InvalidArgumentException;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Class PostgresPasswordResetGrantsTest
 */
final class PostgresPasswordResetGrantsTest extends TestCase
{
    private const string AT = '2030-01-02T12:00:00.000000Z';
    private const string ID = 'a0000000-0000-4000-8000-000000000001';
    private const string EMAIL = 'reset-fixture@example.test';

    /**
     * Reflects only safe identity and timing in the delivery work projections
     */
    public function testWorkProjectionsUsePersistedIdentityAndTiming(): void
    {
        $grant = self::grant();
        $connection = $this->createMock(Connection::class);
        $connection->method('iterateAssociative')->willReturnCallback(static function (string $sql) use ($grant): iterable {
            self::assertStringContainsString('MAX(sequence)', $sql);
            self::assertStringContainsString('u.canonical_email_revision = g.canonical_email_revision', $sql);
            yield StoredPasswordResetGrant::row($grant);
        });
        $repository = new PostgresPasswordResetGrants($connection);
        $due = $repository->findDue(new DateTimeImmutable(self::AT), 1)[0];
        $expired = $repository->findExpired($grant->getExpiresAt(), 1)[0];
        self::assertSame('password_reset', $due->getPurpose());
        self::assertTrue($due->getDeliveryId()->equals($grant->getDelivery()->getId()));
        self::assertEquals(new DateTimeImmutable(self::AT), $due->getDueAt());
        self::assertEquals($grant->getExpiresAt(), $expired->getExpiresAt());
        self::assertTrue($expired->getUserId()->equals($grant->getUserId()));
    }

    /**
     * Rejects invalid work pagination before querying
     */
    #[DataProvider('workLimits')]
    public function testInvalidLimits(bool $expiry, int $limit): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->expects(self::never())->method('iterateAssociative');
        $repository = new PostgresPasswordResetGrants($connection);
        $this->expectException(InvalidArgumentException::class);
        $expiry ? $repository->findExpired(new DateTimeImmutable(self::AT), $limit)
            : $repository->findDue(new DateTimeImmutable(self::AT), $limit);
    }

    /**
     * Supplies limits outside the respective contracts
     *
     * @return iterable<array{bool, int}>
     */
    public static function workLimits(): iterable
    {
        yield [false, 0];
        yield [true, 101];
    }

    /**
     * Rehydrates a generation by grant or delivery identity with its original recovery binding
     */
    public function testHistoricalLookupRehydratesAuthority(): void
    {
        $grant = self::grant();
        $repository = new PostgresPasswordResetGrants($this->connection($grant));
        $restored = $repository->getById($grant->getId());
        self::assertSame(4, $restored?->getAuthority()->getAuthenticationVersion());
        self::assertSame(2, $restored?->getAuthority()->getCanonicalEmailRevision());
        self::assertTrue($repository->getByDeliveryId($grant->getDelivery()->getId())?->getId()->equals($grant->getId()));
        self::assertNull(new PostgresPasswordResetGrants($this->connection(null))->getById($grant->getId()));
    }

    /**
     * Refuses writers without the account fence
     */
    public function testWritesRequireTransaction(): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->expects(self::never())->method('insert');
        $this->expectException(LogicException::class);
        new PostgresPasswordResetGrants($connection)->add(self::grant());
    }

    /**
     * Writes only a pristine generation against current account authority
     */
    #[DataProvider('issuanceCases')]
    public function testIssueUsesCurrentAuthority(bool $existing, bool $matching, bool $expected): void
    {
        $grant = self::grant();
        $connection = $this->connection($existing ? $grant : null, $matching);
        $connection->expects($expected ? self::once() : self::never())->method('insert')->willReturn(1);
        self::assertSame($expected, new PostgresPasswordResetGrants($connection)->add($grant));
    }

    /**
     * Supplies admitted and rejected reset issuance cases
     *
     * @return iterable<string, array{bool, bool, bool}>
     */
    public static function issuanceCases(): iterable
    {
        yield 'first qualified generation' => [false, true, true];
        yield 'already issued' => [true, true, false];
        yield 'binding is stale' => [false, false, false];
    }

    /**
     * Verifies the complete expected state and writes only a valid package transition
     */
    #[DataProvider('transitionCases')]
    public function testReplacementUsesAuthoritativeTransition(string $operation, bool $expected): void
    {
        $now = new DateTimeImmutable(self::AT);
        $claim = CredentialDeliveryClaimToken::generate();
        $grant = self::grant();
        $claimed = $grant->claimDelivery($claim, $now, $now->modify('+30 seconds'));
        $retry = $claimed->failDelivery($claim, $now, CredentialDeliveryFailure::UNEXPECTED_PROVIDER);
        [$before, $after] = match ($operation) {
            'consume', 'lost latest', 'stale user' => [$grant, $grant->consume($now)],
            'revoke' => [$grant, $grant->revoke($now)],
            'expire' => [$grant, $grant->expireDeliveryAt($grant->getExpiresAt())],
            'invalidate' => [$grant, $grant->invalidateDelivery()],
            'claim', 'unrelated claim' => [$grant, $claimed],
            'confirm', 'outcome without claim' => [$claimed, $claimed->confirmDelivery($claim, $now)],
            'permanent failure' => [$claimed, $claimed->failDeliveryPermanently($claim, $now)],
            'retryable failure' => [$claimed, $retry],
            'retry' => [$retry, $retry->requestDeliveryRetry()],
            default => throw new LogicException('Unexpected test outcome.')
        };
        $state = match ($operation) {
            'lost latest' => StoredPasswordResetGrant::row(self::grant()),
            'outcome without claim' => [...StoredPasswordResetGrant::row($grant), 'revision' => 1],
            default => StoredPasswordResetGrant::row($before)
        };
        if ($operation === 'outcome without claim') {
            $before = StoredPasswordResetGrant::hydrate(new \App\Adapter\Persistence\Account\AccountRow($state));
        } elseif ($operation === 'unrelated claim') {
            $after = StoredPasswordResetGrant::hydrate(new \App\Adapter\Persistence\Account\AccountRow([
                ...StoredPasswordResetGrant::row($claimed), 'authentication_version' => 3
            ]));
        }

        $connection = $this->connection($state, $operation !== 'stale user');
        $connection->expects($expected ? self::once() : self::never())->method('update')->willReturn(1);
        self::assertSame($expected, new PostgresPasswordResetGrants($connection)->replace($before, $after));
    }

    /**
     * Supplies lifecycle transitions and stale or unrelated operands
     *
     * @return iterable<array{string, bool}>
     */
    public static function transitionCases(): iterable
    {
        foreach (['consume', 'revoke', 'expire', 'invalidate', 'claim', 'confirm', 'permanent failure', 'retryable failure', 'retry'] as $operation) {
            yield $operation => [$operation, true];
        }

        foreach (['lost latest', 'stale user', 'unrelated claim', 'outcome without claim'] as $operation) {
            yield $operation => [$operation, false];
        }
    }

    /**
     * Rejects a proposed expired consumption that the stored grant cannot perform
     */
    public function testDerivedTransitionCannotConsumeExpiredGrant(): void
    {
        $grant = self::grant();
        $row = StoredPasswordResetGrant::row($grant->invalidateDelivery());
        $fabricated = StoredPasswordResetGrant::hydrate(new \App\Adapter\Persistence\Account\AccountRow([
            ...$row, 'consumed_at' => '2030-01-03T00:00:00.000000Z'
        ]));
        $connection = $this->connection($grant);
        $connection->expects(self::never())->method('update');
        self::assertFalse(new PostgresPasswordResetGrants($connection)->replace($grant, $fabricated));
    }

    /**
     * Keeps the terminal predecessor and inserts the qualified successor together
     */
    #[DataProvider('successorCases')]
    public function testSuccessorRespectsLatestAuthority(string $case): void
    {
        $pending = self::grant();
        $terminal = $pending->revoke(new DateTimeImmutable(self::AT));
        $successor = self::grant();
        $connection = $this->connection(match ($case) {
            'append' => $terminal,
            'stale' => self::grant(),
            default => $pending
        });
        $connection->method('transactional')->willReturnCallback(static fn (Closure $write): mixed => $write());
        $connection->expects(in_array($case, ['replace', 'insert refused'], true) ? self::once() : self::never())
            ->method('update')->willReturn(1);
        $connection->expects(in_array($case, ['replace', 'insert refused', 'append'], true) ? self::once() : self::never())
            ->method('insert')->willReturn($case === 'insert refused' ? 0 : 1);
        $repository = new PostgresPasswordResetGrants($connection);
        if ($case === 'insert refused') {
            $this->expectException(LogicException::class);
        }

        $result = $case === 'append' ? $repository->appendAfterTerminal($terminal, $successor)
            : $repository->replaceWithSuccessor($pending, $case === 'nonterminal' ? $pending : $terminal, $successor);
        self::assertSame(in_array($case, ['append', 'replace'], true), $result);
    }

    /**
     * Supplies valid successor writes and rejected predecessors
     *
     * @return iterable<array{string}>
     */
    public static function successorCases(): iterable
    {
        foreach (['append', 'replace', 'stale', 'insert refused', 'nonterminal'] as $case) {
            yield $case => [$case];
        }
    }

    /**
     * Creates pristine reset authority for the synthetic account
     */
    private static function grant(): PasswordResetGrant
    {
        $now = new DateTimeImmutable(self::AT);
        return PasswordResetGrant::issue(
            UserId::fromString(self::ID),
            PasswordResetCredential::fromString(bin2hex(random_bytes(24))),
            $now,
            $now->modify('+1 hour'),
            EmailAddress::fromString(self::EMAIL),
            'synthetic encrypted material',
            new RecoveryAuthority(4, 2)
        );
    }

    /**
     * Supplies authoritative rows without opening a database
     *
     * @param PasswordResetGrant|array<string, string|int|null>|null $grant
     */
    private function connection(PasswordResetGrant|array|null $grant, bool $matching = true): Connection
    {
        $connection = $this->createMock(Connection::class);
        $connection->method('isTransactionActive')->willReturn(true);
        $connection->method('fetchOne')->willReturn(false);
        $connection->method('fetchAssociative')->willReturnCallback(static function (string $query) use ($grant, $matching): array|false {
            if (str_contains($query, 'FROM account_user')) {
                return [
                    'id'                       => self::ID,
                    'email'                    => self::EMAIL,
                    'canonical_email'          => self::EMAIL,
                    'state'                    => 'active',
                    'created_at'               => self::AT,
                    'updated_at'               => self::AT,
                    'password_hash'            => password_hash('test-fixture-only', PASSWORD_BCRYPT, ['cost' => 4]),
                    'authentication_version'   => $matching ? 4 : 5,
                    'authentication_revision'  => 3,
                    'assignment_revision'      => 1,
                    'canonical_email_revision' => 2,
                    'role_id'                  => 'a0000000-0000-4000-8000-000000000002',
                    'additional_role_id'       => null
                ];
            }

            return $grant instanceof PasswordResetGrant ? StoredPasswordResetGrant::row($grant) : ($grant ?? false);
        });

        return $connection;
    }
}
