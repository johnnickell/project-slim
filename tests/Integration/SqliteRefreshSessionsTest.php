<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Adapter\Persistence\Account\SqliteRefreshSessions;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Fight\AccessControl\Domain\AccessControl\RefreshSession\RefreshCredential;
use Fight\AccessControl\Domain\AccessControl\RefreshSession\RefreshSession;
use Fight\AccessControl\Domain\AccessControl\RefreshSession\RefreshSessionId;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class SqliteRefreshSessionsTest extends TestCase
{
    private Connection $connection;
    private SqliteRefreshSessions $sessions;

    protected function setUp(): void
    {
        $this->connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $this->connection->getNativeConnection()->exec((string) file_get_contents(
            dirname(__DIR__, 2).'/migrations/001-account-sessions.sql'
        ));
        $this->sessions = new SqliteRefreshSessions($this->connection);
    }

    public function test_rotation_commits_digest_history_and_refuses_stale_replacement(): void
    {
        [$before, $credential, $at] = $this->start();
        $newCredential = $this->credential();
        $after = $before->rotate($newCredential, $at->modify('+1 minute'), $at->modify('+31 minutes'));

        self::assertTrue($this->connection->transactional(fn (): bool => $this->sessions->replace($before, $after)));

        self::assertNull($this->sessions->getByCredential($credential));
        self::assertSame(1, $this->sessions->getByUsedCredential($credential)?->getRevision());
        self::assertSame($before->getId()->toString(), $this->sessions->getByCredential($newCredential)?->getId()->toString());
        self::assertFalse($this->connection->transactional(fn (): bool => $this->sessions->replace($before, $before->revoke())));
    }

    public function test_rotation_rolls_back_history_and_preserves_current_authority(): void
    {
        [$before, $credential, $at] = $this->start();
        $newCredential = $this->credential();
        $after = $before->rotate($newCredential, $at->modify('+1 minute'), $at->modify('+31 minutes'));

        try {
            $this->connection->transactional(function () use ($before, $after): never {
                if (!$this->sessions->replace($before, $after)) {
                    self::fail('The current generation should be eligible for rotation.');
                }
                throw new RuntimeException('Stop after the staged rotation.');
            });
        } catch (RuntimeException $failure) {
            self::assertSame('Stop after the staged rotation.', $failure->getMessage());
        }

        self::assertNull($this->sessions->getByUsedCredential($credential));
        self::assertNull($this->sessions->getByCredential($newCredential));
        self::assertSame(0, $this->sessions->getByCredential($credential)?->getRevision());
    }

    /** @return array{RefreshSession, RefreshCredential, DateTimeImmutable} */
    private function start(): array
    {
        $credential = $this->credential();
        $at = new DateTimeImmutable('2026-12-06T20:00:00Z');
        $session = RefreshSession::start(
            RefreshSessionId::generate(),
            UserId::generate(),
            $credential,
            $at,
            $at->modify('+30 minutes'),
            $at->modify('+8 hours'),
            1,
            false
        );
        $this->connection->transactional(fn () => $this->sessions->add($session));

        return [$session, $credential, $at];
    }

    private function credential(): RefreshCredential
    {
        return RefreshCredential::fromString(bin2hex(random_bytes(32)));
    }
}
