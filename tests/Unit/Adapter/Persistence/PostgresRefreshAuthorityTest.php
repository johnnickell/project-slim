<?php

declare(strict_types=1);

namespace Tests\Unit\Adapter\Persistence;

use App\Adapter\Persistence\Account\PostgresRefreshSessions;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Fight\AccessControl\Domain\AccessControl\RefreshSession\RefreshCredential;
use Fight\AccessControl\Domain\AccessControl\RefreshSession\RefreshSession;
use Fight\AccessControl\Domain\AccessControl\RefreshSession\RefreshSessionId;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\Common\Domain\Repository\Pagination;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;

/**
 * Class PostgresRefreshAuthorityTest
 */
final class PostgresRefreshAuthorityTest extends TestCase
{
    private const string USER = '1a000000-0000-4000-8000-000000000001';
    private const string SESSION = '1a000000-0000-4000-8000-000000000002';
    private const string START = '2030-01-01T00:00:00.000000+00:00';
    private const string IDLE = '2030-01-01T00:30:00.000000+00:00';
    private const string END = '2030-01-01T08:00:00.000000+00:00';

    /**
     * Sets the new digest and records the predecessor only if the write replaced live authority
     */
    #[DataProvider('outcomes')]
    public function testReplacementKeepsHistoryOnlyForCommittedRotation(string $operation, int $affected): void
    {
        $before = $this->session();
        $next = RefreshCredential::fromString(str_repeat('b', 64));
        $after = $operation === 'revoke' ? $before->revoke() : $before->rotate(
            $next,
            new DateTimeImmutable('2030-01-01T00:01:00Z'),
            new DateTimeImmutable('2030-01-01T00:31:00Z')
        );
        $digest = $before->getCredentialDigest();
        $connection = $this->createMock(Connection::class);
        $connection->method('isTransactionActive')->willReturn(true);
        $connection->expects(self::once())->method('update')->with(
            'account_refresh_session',
            self::callback(static fn (array $row): bool => $row['revision'] === 1
                && $row['digest'] === ($operation === 'revoke' ? $digest : $next->digest())
                && $row['revoked'] === (int) ($operation === 'revoke')),
            self::callback(static fn (array $row): bool => $row['id'] === self::SESSION
                && $row['digest'] === $digest && $row['revision'] === 0)
        )->willReturn($affected);
        $connection->expects($operation === 'rotate' && $affected === 1 ? self::once() : self::never())
            ->method('insert')->with('account_refresh_history', [
                'session_id' => self::SESSION, 'revision' => 1, 'digest' => $digest
            ]);

        self::assertSame($affected === 1, new PostgresRefreshSessions($connection)->replace($before, $after));
    }

    /**
     * Supplies distinct storage outcomes for rotation and revocation
     *
     * @return iterable<string, array{string, int}>
     */
    public static function outcomes(): iterable
    {
        yield 'rotation keeps prior digest' => ['rotate', 1];
        yield 'lost compare and swap keeps no history' => ['rotate', 0];
        yield 'revocation keeps no new history' => ['revoke', 1];
    }

    /**
     * Rejects an unchanged revision rather than treating it as a successful replacement
     */
    public function testUnchangedRevisionCannotBeWritten(): void
    {
        $session = $this->session();
        $connection = $this->createMock(Connection::class);
        $connection->method('isTransactionActive')->willReturn(true);
        $connection->expects(self::never())->method('update');

        self::assertFalse(new PostgresRefreshSessions($connection)->replace($session, $session));
    }

    /**
     * Rejects starting a session from revoked authority
     */
    public function testRevokedSessionCannotBeInsertedAsNew(): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->method('isTransactionActive')->willReturn(true);
        $connection->expects(self::never())->method('insert');
        $this->expectException(LogicException::class);

        new PostgresRefreshSessions($connection)->add($this->session()->revoke());
    }

    /**
     * Refuses to persist new session authority outside its transaction
     */
    public function testSessionWriteRequiresTransaction(): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->method('isTransactionActive')->willReturn(false);
        $connection->expects(self::never())->method('insert');
        $this->expectExceptionMessage('Account session writes require a transaction.');
        $this->expectException(LogicException::class);

        new PostgresRefreshSessions($connection)->add($this->session());
    }

    /**
     * Reports only usable sessions in the active page total
     */
    public function testIdleExpiryIsExcludedFromActiveTotal(): void
    {
        $current = $this->row();
        $expired = array_replace($current, [
            'id' => '1a000000-0000-4000-8000-000000000003', 'idle_expires_at' => '2030-01-01T00:05:00Z'
        ]);
        $connection = $this->createStub(Connection::class);
        $connection->method('fetchAllAssociative')->willReturn([$expired, $current]);

        $page = new PostgresRefreshSessions($connection)->getByUserId(
            UserId::fromString(self::USER),
            new DateTimeImmutable('2030-01-01T00:05:00Z'),
            new Pagination(1, 10)
        );

        self::assertSame(1, $page->totalRecords());
    }

    /**
     * Restores used digest authority without making it the current credential
     */
    public function testPriorDigestIsRetainedOnlyInHistory(): void
    {
        $old = RefreshCredential::fromString(str_repeat('b', 64));
        $connection = $this->createStub(Connection::class);
        $connection->method('fetchAssociative')->willReturnCallback(fn (string $sql, array $params): array|false =>
            str_contains($sql, 'used.digest = ?') && $params === [$old->digest()] ? array_replace($this->row(), [
                'history' => json_encode([$old->digest()], JSON_THROW_ON_ERROR), 'revision' => 1,
                'last_activity_at' => '2030-01-01T00:01:00Z'
            ]) : false);
        $repository = new PostgresRefreshSessions($connection);

        $restored = $repository->getByUsedCredential($old);

        self::assertNotNull($restored);
        self::assertTrue($restored->matchesUsedCredential($old));
        self::assertFalse($restored->matchesCredential($old));
        self::assertNull($repository->getByCredential($old));
    }

    /**
     * Refuses to infer authority from malformed persisted session values
     */
    #[DataProvider('malformedRows')]
    public function testMalformedRowFailsClosed(string $column, mixed $value): void
    {
        $connection = $this->createStub(Connection::class);
        $connection->method('fetchAssociative')->willReturn(array_replace($this->row(), [$column => $value]));
        $this->expectException(UnexpectedValueException::class);

        new PostgresRefreshSessions($connection)->getById(RefreshSessionId::fromString(self::SESSION));
    }

    /**
     * Supplies untrusted representations that must not be coerced into authority
     *
     * @return iterable<string, array{string, mixed}>
     */
    public static function malformedRows(): iterable
    {
        yield 'missing history' => ['history', null];
        yield 'object history' => ['history', '{"digest":"bad"}'];
        yield 'non-string digest' => ['history', '[1]'];
        yield 'empty identity' => ['id', ''];
        yield 'string revision' => ['revision', '0'];
    }

    /**
     * Supplies a new synthetic session
     */
    private function session(): RefreshSession
    {
        return RefreshSession::start(
            RefreshSessionId::fromString(self::SESSION),
            UserId::fromString(self::USER),
            RefreshCredential::fromString(str_repeat('a', 64)),
            new DateTimeImmutable(self::START),
            new DateTimeImmutable(self::IDLE),
            new DateTimeImmutable(self::END),
            1,
            false
        );
    }

    /**
     * Supplies the DBAL representation of a usable session
     *
     * @return array<string, int|string>
     */
    private function row(): array
    {
        return [
            'id' => self::SESSION, 'user_id' => self::USER, 'digest' => $this->session()->getCredentialDigest(),
            'created_at' => self::START, 'last_activity_at' => self::START, 'idle_expires_at' => self::IDLE,
            'absolute_expires_at' => self::END, 'authentication_version' => 1, 'remembered' => 0,
            'revision' => 0, 'revoked' => 0, 'history' => '[]'
        ];
    }
}
