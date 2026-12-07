<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Adapter\Persistence\Account\AccountDatabase;
use App\Adapter\Persistence\Account\LegacySqliteImport;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;

final class LegacySqliteImportTest extends PostgresTestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/slim-import-'.bin2hex(random_bytes(8));
        mkdir($this->directory, 0700);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->directory.'/*') ?: [] as $file) {
            unlink($file);
        }
        rmdir($this->directory);
        parent::tearDown();
    }

    public function testImportsShippedRowsAndSequenceWithoutRecreatingRevokedAuthority(): void
    {
        [$account, $admission] = $this->snapshots();
        $before = [hash_file('sha256', $account), hash_file('sha256', $admission)];
        $database = $this->postgres(false);

        LegacySqliteImport::run($database, $account, $admission);

        $target = $database->open();
        $source = new PDO('sqlite:'.$account);
        foreach ([
            'account_role', 'account_user', 'account_first_admin', 'account_owned_session_permission',
            'account_refresh_session', 'account_refresh_history', 'account_activation_grant', 'account_password_reset'
        ] as $table) {
            $sql = 'SELECT * FROM '.$table;
            self::assertSame($source->query($sql)->fetchAll(PDO::FETCH_ASSOC), $target->fetchAllAssociative($sql));
        }
        self::assertSame(1, $target->fetchOne('SELECT COUNT(*) FROM attempt'));
        self::assertSame(8, $target->fetchOne("SELECT nextval(pg_get_serial_sequence('account_activation_grant', 'sequence'))"));
        self::assertSame(10, $target->fetchOne("SELECT nextval(pg_get_serial_sequence('account_password_reset', 'sequence'))"));
        self::assertSame($before, [hash_file('sha256', $account), hash_file('sha256', $admission)]);
        $this->expectExceptionMessage('PostgreSQL account setup failed');
        LegacySqliteImport::run($database, $account, $admission);
    }

    public function testFailedImportPublishesNothingAndCanBeRetried(): void
    {
        [$account, $admission] = $this->snapshots();
        $database = $this->postgres(false);
        new PDO('sqlite:'.$admission)->exec('DROP TABLE attempt');
        $before = [hash_file('sha256', $account), hash_file('sha256', $admission)];
        try {
            LegacySqliteImport::run($database, $account, $admission);
            self::fail('Missing admission data must not publish the account data already staged.');
        } catch (RuntimeException $failure) {
            self::assertStringStartsWith('PostgreSQL account setup failed.', $failure->getMessage());
        }
        self::assertSame($before, [hash_file('sha256', $account), hash_file('sha256', $admission)]);
        try {
            $database->open();
            self::fail('A failed import must not enable account storage.');
        } catch (RuntimeException $failure) {
            self::assertStringContainsString('not prepared', $failure->getMessage());
        }
        new PDO('sqlite:'.$admission)->exec('CREATE TABLE attempt (bucket TEXT NOT NULL, at INTEGER NOT NULL) STRICT');

        LegacySqliteImport::run($database, $account, $admission);
        self::assertSame('fixture-user', $database->open()->fetchOne('SELECT user_id FROM account_first_admin'));
    }

    #[DataProvider('unsafeSnapshots')]
    public function testRefusesUnsafeSnapshotsBeforePreparingTheDestination(string $problem, string $message): void
    {
        [$account, $admission] = $this->snapshots();
        if ($problem === 'symlink') {
            $link = $this->directory.'/snapshot-link';
            symlink($account, $link);
            $account = $link;
        } elseif ($problem === 'journal') {
            file_put_contents($account.'-journal', 'fixture');
        } else {
            // Orphan a page so SQLite opens the snapshot but reports a failed integrity check.
            new PDO('sqlite:'.$account)->exec(<<<'SQL'
                CREATE TABLE synthetic_orphan (id INTEGER);
                PRAGMA writable_schema = ON;
                DELETE FROM sqlite_schema WHERE name = 'synthetic_orphan';
                PRAGMA writable_schema = RESET;
                SQL);
        }
        $database = new AccountDatabase(
            static fn (): never => self::fail('An unsafe snapshot must not reach the destination.'),
            static fn (): never => self::fail('An unsafe snapshot must not start setup.')
        );
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage($message);

        LegacySqliteImport::run($database, $account, $admission);
    }

    /** @return iterable<string, array{string, string}> */
    public static function unsafeSnapshots(): iterable
    {
        yield 'symlink' => ['symlink', 'Supply absolute paths to regular SQLite snapshots.'];
        yield 'journal' => ['journal', 'Close legacy writers and create standalone SQLite snapshots.'];
        yield 'integrity failure' => ['damaged', 'SQLite snapshot integrity check failed.'];
    }

    /** @return array{string, string} */
    private function snapshots(): array
    {
        $account = $this->directory.'/old-account.sqlite';
        $admission = $this->directory.'/old-admission.sqlite';
        $source = new PDO('sqlite:'.$account);
        foreach (['001-account-sessions', '002-password-reset', '003-owned-session-permissions'] as $migration) {
            $source->exec((string) file_get_contents(dirname(__DIR__, 2).'/migrations/'.$migration.'.sql'));
        }
        $source->exec(<<<'SQL'
            PRAGMA user_version = 3;
            INSERT INTO account_role VALUES ('fixture-role', 'ROLE_SUPER_ADMIN', 'fixture-revision', '2030-01-01', '2030-01-01');
            INSERT INTO account_user VALUES ('fixture-user', 'fixture@example.test', 'fixture@example.test', 'ACTIVE',
                '2030-01-01', '2030-01-01', 'synthetic-hash', 2, 3, 4, 5, 'fixture-role');
            INSERT INTO account_first_admin VALUES (1, 'fixture-user');
            DELETE FROM account_owned_session_permission WHERE permission = 'DELETE_OWN_SESSIONS';
            INSERT INTO account_refresh_session VALUES ('fixture-session', 'fixture-user', 'fixture-current',
                '2030-01-01', '2030-01-01', '2030-01-02', '2030-01-03', 2, 1, 1, 0);
            INSERT INTO account_refresh_history VALUES ('fixture-session', 1, 'fixture-used');
            INSERT INTO account_activation_grant VALUES (7, 'fixture-invite', 'fixture-user', 'PRIVATE_INVITATION',
                lower(hex(zeroblob(32))), '2030-01-09', NULL, NULL, 2, 'fixture-delivery', 'fixture@example.test',
                'synthetic-invite-ciphertext', 'PENDING', '2030-01-01', NULL, NULL, NULL, 0, NULL, NULL, NULL);
            INSERT INTO account_password_reset VALUES (9, 'fixture-reset', 'fixture-user', 2, 5, lower(hex(zeroblob(32))),
                '2030-01-09', NULL, NULL, 2, 'fixture-recovery', 'fixture@example.test', 'synthetic-reset-ciphertext',
                'PENDING', '2030-01-01', NULL, NULL, NULL, 0, NULL, NULL, NULL);
            SQL);
        new PDO('sqlite:'.$admission)->exec(<<<'SQL'
            CREATE TABLE attempt (bucket TEXT NOT NULL, at INTEGER NOT NULL) STRICT;
            INSERT INTO attempt VALUES ('synthetic-bucket', 12345);
            SQL);

        return [$account, $admission];
    }
}
