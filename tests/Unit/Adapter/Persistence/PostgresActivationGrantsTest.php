<?php

declare(strict_types=1);

namespace Tests\Unit\Adapter\Persistence;

use App\Adapter\Persistence\Account\AccountRow;
use App\Adapter\Persistence\Account\PostgresActivationGrants;
use App\Adapter\Persistence\Account\StoredActivationGrant;
use ArrayIterator;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Query\QueryBuilder;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\ActivationCredential;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\ActivationGrant;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\ActivationOrigin;
use Fight\AccessControl\Domain\AccessControl\CredentialDelivery\CredentialDeliveryClaimToken;
use Fight\AccessControl\Domain\AccessControl\CredentialDelivery\CredentialDeliveryFailure;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\Common\Domain\Value\Internet\EmailAddress;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;

/**
 * Class PostgresActivationGrantsTest
 */
final class PostgresActivationGrantsTest extends TestCase
{
    private const string NOW = '2030-01-01T00:00:00Z';

    /**
     * Loads activation work without exposing delivery material in the work references
     */
    public function testDeliveryWorkReferencesRetainIdentityAndRevision(): void
    {
        $now = new DateTimeImmutable(self::NOW);
        $grant = $this->issue(UserId::generate());
        $connection = $this->createStub(Connection::class);
        $connection->method('iterateAssociative')->willReturnCallback(static fn (): ArrayIterator => new ArrayIterator([StoredActivationGrant::row($grant)]));
        $repository = new PostgresActivationGrants($connection);

        [$due] = $repository->findDue($now, 1);
        [$expired] = $repository->findExpired($now->modify('+1 day'), 1);

        self::assertSame('activation', $due->getPurpose());
        self::assertTrue($grant->getDelivery()->getId()->equals($due->getDeliveryId()));
        self::assertEquals($now, $due->getDueAt());
        self::assertTrue($grant->getUserId()->equals($expired->getUserId()));
        self::assertEquals($now->modify('+1 day'), $expired->getExpiresAt());
        self::assertSame(0, $expired->getRevision());
    }

    /**
     * Rejects an unbounded expiry scan before reading storage
     */
    public function testExpiryScanRejectsOversizedLimit(): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->expects(self::never())->method('iterateAssociative');
        $this->expectException(\InvalidArgumentException::class);

        new PostgresActivationGrants($connection)->findExpired(new DateTimeImmutable(self::NOW), 101);
    }

    /**
     * Rejects a zero due-work limit before reading storage
     */
    public function testDueScanRejectsZeroLimit(): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->expects(self::never())->method('iterateAssociative');
        $this->expectException(\InvalidArgumentException::class);

        new PostgresActivationGrants($connection)->findDue(new DateTimeImmutable(self::NOW), 0);
    }

    /**
     * Refuses to insert duplicate or non-pristine activation authority
     */
    public function testRegisteredIdentityCannotBeIssuedAgain(): void
    {
        $grant = $this->issue(UserId::generate());
        $connection = $this->createMock(Connection::class);
        $connection->method('isTransactionActive')->willReturn(true);
        $connection->method('fetchAssociative')->willReturn(false);
        $connection->method('fetchOne')->willReturn(1);
        $connection->expects(self::never())->method('insert');

        self::assertFalse(new PostgresActivationGrants($connection)->add($grant));
    }

    /**
     * Refuses an activation write without the transaction fence
     */
    public function testGrantWriteRequiresTransaction(): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->method('isTransactionActive')->willReturn(false);
        $connection->expects(self::never())->method('fetchAssociative');
        $this->expectException(LogicException::class);

        new PostgresActivationGrants($connection)->add($this->issue(UserId::generate()));
    }

    /**
     * Accepts a transition derived from the exact stored state and writes its durable outcome
     */
    #[DataProvider('outcomes')]
    public function testTransitionProjectsExpectedDeliveryOutcome(string $transition, string $status): void
    {
        $now = new DateTimeImmutable(self::NOW);
        $at = $now->modify('+1 second');
        $token = CredentialDeliveryClaimToken::generate();
        $grant = $this->issue(UserId::generate());
        $claimed = $grant->claimDelivery($token, $now, $now->modify('+1 minute'));
        $retry = $claimed->failDelivery($token, $at, CredentialDeliveryFailure::RETRYABLE_PROVIDER);
        [$before, $after] = match ($transition) {
            'claim' => [$grant, $claimed],
            'confirm' => [$claimed, $claimed->confirmDelivery($token, $at)],
            'permanent' => [$claimed, $claimed->failDeliveryPermanently($token, $at)],
            'retryable' => [$claimed, $retry],
            'retry' => [$retry, $retry->requestDeliveryRetry()],
            'expire' => [$grant, $grant->expireDeliveryAt($now->modify('+1 day'))],
            'expire retry' => [$retry, $retry->expireDeliveryAt($now->modify('+1 day'))],
            'revoke' => [$grant, $grant->revoke($at)],
            'consume' => [$grant, $grant->consume($at)]
        };
        $connection = $this->createMock(Connection::class);
        $connection->method('isTransactionActive')->willReturn(true);
        $connection->method('fetchAssociative')->willReturn(StoredActivationGrant::row($before));
        $connection->expects(self::once())->method('update')->with(
            'account_activation_grant',
            self::callback(static fn (array $row): bool => $row['status'] === $status
                && $row['revision'] === $before->getRevision() + 1
                && ($row['ciphertext'] !== null) === in_array($status, ['claimed', 'retry_pending', 'pending'], true)),
            ['id' => $grant->getId()->toString()]
        )->willReturn(1);

        self::assertTrue(new PostgresActivationGrants($connection)->replace($before, $after));
    }

    /**
     * Supplies delivery outcomes with their storage status
     *
     * @return iterable<string, array{string, string}>
     */
    public static function outcomes(): iterable
    {
        yield 'claim' => ['claim', 'claimed'];
        yield 'confirm and erase' => ['confirm', 'delivered'];
        yield 'permanent failure and erase' => ['permanent', 'permanent_failure'];
        yield 'retain for automatic retry' => ['retryable', 'retry_pending'];
        yield 'request manual retry' => ['retry', 'pending'];
        yield 'expire and erase' => ['expire', 'expired'];
        yield 'expire after retryable provider outcome' => ['expire retry', 'expired'];
        yield 'revoke and erase' => ['revoke', 'invalidated'];
        yield 'consume and erase' => ['consume', 'invalidated'];
    }

    /**
     * Refuses to overwrite a current claim from a stale pending snapshot
     */
    public function testStalePredecessorCannotEraseCurrentClaim(): void
    {
        $now = new DateTimeImmutable(self::NOW);
        $grant = $this->issue(UserId::generate());
        $claimed = $grant->claimDelivery(CredentialDeliveryClaimToken::generate(), $now, $now->modify('+1 minute'));
        $connection = $this->createMock(Connection::class);
        $connection->method('isTransactionActive')->willReturn(true);
        $connection->method('fetchAssociative')->willReturn(StoredActivationGrant::row($claimed));
        $connection->expects(self::never())->method('update');

        self::assertFalse(new PostgresActivationGrants($connection)->replace($grant, $grant->revoke($now)));
    }

    /**
     * Rejects proposed outcomes from a different history of the same invitation
     */
    #[DataProvider('divergentTransitions')]
    public function testReplacementRequiresExactPredecessorAuthority(string $proposal): void
    {
        $now = new DateTimeImmutable(self::NOW);
        $when = $now->modify('+1 second');
        $grant = $this->issue(UserId::generate());
        $token = CredentialDeliveryClaimToken::generate();
        $claimed = $grant->claimDelivery($token, $now, $now->modify('+1 minute'));
        $revoked = $grant->revoke($now);
        [$stored, $replacement] = match ($proposal) {
            'no change' => [$grant, $grant],
            'terminal cannot claim' => [$revoked, $claimed->claimDelivery(
                CredentialDeliveryClaimToken::generate(), $now->modify('+1 minute'), $now->modify('+2 minutes')
            )],
            'unrelated revocation' => [$revoked, $claimed->revoke($when)],
            'no authoritative claim' => [$revoked, $claimed->confirmDelivery($token, $when)]
        };
        $connection = $this->createMock(Connection::class);
        $connection->method('isTransactionActive')->willReturn(true);
        $connection->method('fetchAssociative')->willReturn(StoredActivationGrant::row($stored));
        $connection->expects(self::never())->method('update');

        self::assertFalse(new PostgresActivationGrants($connection)->replace($stored, $replacement));
    }

    /**
     * Supplies valid snapshots which cannot follow the stored predecessor
     *
     * @return iterable<string, array{string}>
     */
    public static function divergentTransitions(): iterable
    {
        yield 'same revision' => ['no change'];
        yield 'claim after authority was revoked' => ['terminal cannot claim'];
        yield 'terminal state cannot be rewritten by another history' => ['unrelated revocation'];
        yield 'cannot confirm delivery without a current claim' => ['no authoritative claim'];
    }

    /**
     * Adds a fresh generation only when its predecessor no longer holds authority or material
     */
    #[DataProvider('predecessors')]
    public function testSuccessorRequiresTerminalPredecessor(bool $terminal): void
    {
        $user = UserId::generate();
        $latest = $this->issue($user);
        if ($terminal) {
            $latest = $latest->consume(new DateTimeImmutable(self::NOW));
        }

        $successor = $this->issue($user, 'b');
        $connection = $this->createMock(Connection::class);
        $connection->method('isTransactionActive')->willReturn(true);
        $connection->method('fetchAssociative')->willReturn(StoredActivationGrant::row($latest));
        $connection->method('fetchOne')->willReturn(false);
        $connection->expects($terminal ? self::once() : self::never())->method('insert')->with(
            'account_activation_grant',
            self::callback(static fn (array $row): bool => $row['user_id'] === $user->toString()
                && $row['status'] === 'pending' && $row['revision'] === 0)
        );

        self::assertSame($terminal, new PostgresActivationGrants($connection)->addSuccessor($successor));
    }

    /**
     * Persists a successor only if the current predecessor was successfully retired
     */
    #[DataProvider('retirements')]
    public function testReplacementCannotLeaveTwoLiveGrants(int $affected): void
    {
        $predecessor = $this->issue(UserId::generate());
        $retired = $predecessor->revoke(new DateTimeImmutable(self::NOW));
        $next = $this->issue($predecessor->getUserId(), 'b');
        $connection = $this->createMock(Connection::class);
        $connection->method('isTransactionActive')->willReturn(true);
        $connection->method('fetchAssociative')->willReturn(StoredActivationGrant::row($predecessor));
        $connection->method('fetchOne')->willReturn(false);
        $connection->expects(self::once())->method('update')->with(
            'account_activation_grant',
            self::callback(static fn (array $row): bool => $row['status'] === 'invalidated' && $row['ciphertext'] === null),
            ['id' => $predecessor->getId()->toString()]
        )->willReturn($affected);
        $connection->expects($affected === 1 ? self::once() : self::never())->method('insert')->with(
            'account_activation_grant',
            self::callback(static fn (array $row): bool => $row['user_id'] === $predecessor->getUserId()->toString()
                && $row['id'] === $next->getId()->toString() && $row['status'] === 'pending')
        );

        self::assertSame($affected === 1, new PostgresActivationGrants($connection)->replaceWithSuccessor($predecessor, $retired, $next));
    }

    /**
     * Supplies optimistic replacement outcomes
     *
     * @return iterable<string, array{int}>
     */
    public static function retirements(): iterable
    {
        yield 'predecessor retired' => [1];
        yield 'retirement did not affect predecessor' => [0];
    }

    /**
     * Preserves a bootstrap marker when hydrating a stored grant
     */
    public function testHydratesMarkedGrant(): void
    {
        $row = StoredActivationGrant::row($this->issue(UserId::generate()));
        $row['bootstrap'] = 1;

        $grant = StoredActivationGrant::hydrate(new AccountRow($row));

        self::assertTrue($grant->isBootstrap());
        self::assertSame(1, StoredActivationGrant::row($grant)['bootstrap']);
    }

    /**
     * Rejects an invalid stored marker instead of treating it as an ordinary invitation
     */
    public function testRejectsInvalidStoredMarker(): void
    {
        $row = StoredActivationGrant::row($this->issue(UserId::generate()));
        $row['bootstrap'] = 2;

        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessage('Invalid stored bootstrap marker.');
        StoredActivationGrant::hydrate(new AccountRow($row));
    }

    /**
     * Refuses a successor when the marked predecessor cannot be locked or retired
     */
    #[DataProvider('unavailableBootstrapPredecessors')]
    public function testBootstrapSuccessorRequiresLockedRetirement(int|false $locked): void
    {
        $user = UserId::generate();
        $predecessor = $this->issue($user, bootstrap: true);
        $retired = $predecessor->revoke(new DateTimeImmutable(self::NOW));
        $next = $this->issue($user, 'b', bootstrap: true);
        $connection = $this->createMock(Connection::class);
        $connection->method('isTransactionActive')->willReturn(true);
        $connection->method('fetchAssociative')->willReturn(StoredActivationGrant::row($predecessor));
        $connection->method('fetchOne')->willReturn(false, $locked);
        $connection->method('createQueryBuilder')->willReturn(new QueryBuilder($connection));
        $connection->expects($locked === 1 ? self::once() : self::never())->method('executeStatement')->willReturn(0);
        $connection->expects(self::never())->method('insert');

        $repository = new PostgresActivationGrants($connection);
        self::assertFalse($repository->replaceWithSuccessor($predecessor, $retired, $next));
    }

    /**
     * Supplies normal database results that prevent retiring the predecessor
     *
     * @return iterable<string, array{int|false}>
     */
    public static function unavailableBootstrapPredecessors(): iterable
    {
        yield 'predecessor row absent' => [false];
        yield 'locked but retirement did not affect predecessor' => [1];
    }

    /**
     * Reads a grant by grant identity without falling back to the User or delivery identity
     */
    public function testReadsExactGrantIdentity(): void
    {
        $grant = $this->issue(UserId::generate());
        $connection = $this->createMock(Connection::class);
        $connection->expects(self::once())->method('fetchAssociative')->with(
            self::stringContains('WHERE id = ?'),
            [$grant->getId()->toString()]
        )->willReturn(StoredActivationGrant::row($grant));

        self::assertEquals($grant->getId(), new PostgresActivationGrants($connection)->getById($grant->getId())?->getId());
    }

    /**
     * Supplies live and terminal predecessor cases
     *
     * @return iterable<string, array{bool}>
     */
    public static function predecessors(): iterable
    {
        yield 'live grant' => [false];
        yield 'consumed grant' => [true];
    }

    /**
     * Builds an invitation containing only synthetic data
     */
    private function issue(UserId $user, string $fixture = 'a', bool $bootstrap = false): ActivationGrant
    {
        $now = new DateTimeImmutable(self::NOW);

        return ActivationGrant::issue(
            ActivationOrigin::PRIVATE_INVITATION,
            $user,
            ActivationCredential::fromString(str_repeat($fixture, 64)),
            $now,
            $now->modify('+1 day'),
            EmailAddress::fromString('synthetic@example.test'),
            'synthetic encrypted material',
            bootstrap: $bootstrap
        );
    }
}
