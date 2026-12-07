<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Adapter\Persistence\Account\AccountDatabase;
use App\Adapter\Persistence\Account\PostgresAccountUnitOfWork;
use App\Adapter\Persistence\Account\PostgresRefreshSessions;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\DriverException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Fight\AccessControl\Domain\AccessControl\RefreshSession\RefreshCredential;
use Fight\AccessControl\Domain\AccessControl\RefreshSession\RefreshSession;
use Fight\AccessControl\Domain\AccessControl\RefreshSession\RefreshSessionId;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use RuntimeException;

final class PostgresRefreshSessionsTest extends PostgresTestCase
{
    private AccountDatabase $database;
    private Connection $connection;
    private PostgresRefreshSessions $sessions;

    protected function setUp(): void
    {
        $this->database = $this->postgres();
        $this->connection = $this->database->open();
        $this->sessions = new PostgresRefreshSessions($this->connection);
    }

    public function test_rotation_serializes_against_revocation_and_refuses_stale_replacement(): void
    {
        [$before, $credential, $at] = $this->start();
        $newCredential = $this->credential();
        $after = $before->rotate($newCredential, $at->modify('+1 minute'), $at->modify('+31 minutes'));

        $second = $this->database->open();
        self::assertSame('0', $second->fetchOne('SHOW lock_timeout'));
        self::assertSame('0', $second->fetchOne('SHOW statement_timeout'));
        $otherWriter = new PostgresAccountUnitOfWork($second);
        $otherSessions = new PostgresRefreshSessions($second);
        $writer = new PostgresAccountUnitOfWork($this->connection);
        $writer->commitTransactional(function () use ($before, $after, $otherWriter, $otherSessions, $second): void {
            // Watchdog on the holder only: without a writer deadline the regression still terminates.
            $this->connection->executeStatement("SET LOCAL idle_in_transaction_session_timeout = '10s'");
            self::assertTrue($this->sessions->replace($before, $after));
            $started = hrtime(true);
            try {
                $otherWriter->commitTransactional(static fn (): bool => $otherSessions->replace($before, $before->revoke()));
                self::fail('Competing revocation must not enter during rotation.');
            } catch (DriverException $exception) {
                self::assertSame('55P03', $exception->getSQLState());
                self::assertEqualsWithDelta(5.0, (hrtime(true) - $started) / 1e9, 2.0);
                self::assertFalse($second->isTransactionActive());
                self::assertSame('0', $second->fetchOne('SHOW lock_timeout'));
            }
        });

        self::assertNull($this->sessions->getByCredential($credential));
        self::assertSame(1, $this->sessions->getByUsedCredential($credential)?->getRevision());
        self::assertSame($before->getId()->toString(), $this->sessions->getByCredential($newCredential)?->getId()->toString());
        self::assertFalse($otherWriter->commitTransactional(static fn (): bool => $otherSessions->replace($before, $before->revoke())));
        self::assertTrue($otherWriter->commitTransactional(static fn (): bool => $otherSessions->replace($after, $after->revoke())));
        self::assertTrue($this->sessions->getById($after->getId())?->isRevoked());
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

    public function test_a_duplicate_refresh_digest_cannot_create_another_session(): void
    {
        [$original, $credential, $at] = $this->start();
        $duplicate = RefreshSession::start(
            RefreshSessionId::generate(), $original->getUserId(), $credential, $at,
            $at->modify('+30 minutes'), $at->modify('+8 hours'), 1, false
        );
        try {
            $this->connection->transactional(fn () => $this->sessions->add($duplicate));
            self::fail('A credential can identify only one current session.');
        } catch (UniqueConstraintViolationException) {
            self::assertSame(1, $this->connection->fetchOne('SELECT COUNT(*) FROM account_refresh_session'));
        }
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
