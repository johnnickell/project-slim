<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Adapter\Persistence\Account\AccountDatabase;
use App\Adapter\Persistence\Account\AccountRow;
use App\Adapter\Persistence\Account\AccountSettings;
use App\Adapter\Persistence\Account\LegacySqliteImport;
use App\Adapter\Persistence\Account\PostgresLoginThrottle;
use App\Adapter\Persistence\Account\SodiumInvitationCipher;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Tools\DsnParser;
use Fight\AccessControl\Application\AccessControl\RefreshSession\SessionLifecycle;
use Fight\AccessControl\Application\AccessControl\Timing\Service\Clock;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\ActivationDeliveryId;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\ActivationGrantId;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\ActivationOrigin;
use Fight\AccessControl\Domain\AccessControl\PasswordResetGrant\PasswordResetDeliveryId;
use Fight\AccessControl\Domain\AccessControl\PasswordResetGrant\PasswordResetGrantId;
use Fight\AccessControl\Domain\AccessControl\RefreshSession\RefreshCredential;
use Fight\AccessControl\Domain\AccessControl\RefreshSession\RefreshSessionId;
use Fight\AccessControl\Domain\AccessControl\Role\RoleId;
use Fight\AccessControl\Domain\AccessControl\Role\RoleRevision;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\Common\Application\Service\Container;
use Fight\Common\Domain\Value\Internet\EmailAddress;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Psr7\Factory\StreamFactory;
use Symfony\Component\Process\Process;

final class LegacySqliteImportTest extends PostgresTestCase
{
    private const string ORIGIN = 'https://legacy.example.test';
    private const string EMAIL = 'fixture@example.test';
    private string $directory;
    private string $user;
    private string $session;
    private string $otherSession;
    private RefreshCredential $refresh;
    private AccountSettings $settings;
    private DateTimeImmutable $now;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/slim-import-'.bin2hex(random_bytes(8));
        $this->settings = AccountSettings::prepare($this->directory, self::ORIGIN);
        $this->user = UserId::generate()->toString();
        $this->session = RefreshSessionId::generate()->toString();
        $this->otherSession = RefreshSessionId::generate()->toString();
        $this->refresh = RefreshCredential::fromString(bin2hex(random_bytes(32)));
        $this->now = new DateTimeImmutable('now');
    }

    protected function tearDown(): void
    {
        foreach (glob($this->directory.'/*') ?: [] as $file) {
            unlink($file);
        }
        rmdir($this->directory);
        parent::tearDown();
    }

    public function testCliImportPreservesShippedRowsAndUsableAuthority(): void
    {
        [$account, $admission] = $this->snapshots();
        $paths = [$account, $admission, $this->directory.'/settings.json'];
        $before = array_map(static fn (string $path): string|false => hash_file('sha256', $path), $paths);
        $name = 'slim_import_'.bin2hex(random_bytes(8));
        // The Compose test alias has an underscore, which the public DATABASE_URL contract does not accept.
        $host = gethostbyname('postgres_test');
        self::assertNotFalse(filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4));
        $prefix = 'postgresql://slim_test:fixture-only@'.$host.':5432/';
        $parse = new DsnParser(['postgresql' => 'pdo_pgsql']);
        $admin = DriverManager::getConnection($parse->parse($prefix.'slim_test'));
        $admin->executeStatement('CREATE DATABASE '.$name);
        $url = $prefix.$name.'?sslmode=disable';
        $target = DriverManager::getConnection($parse->parse($url));
        try {
            self::assertSame(1, $this->import('https://other.example.test', $account, $admission, $url));
            self::assertSame(0, $target->fetchOne("SELECT count(*) FROM pg_tables WHERE schemaname = 'public'"));
            self::assertSame(0, $this->import(self::ORIGIN, $account, $admission, $url));
            $source = new PDO('sqlite:'.$account);
            foreach ([
                'account_role' => 'id', 'account_user' => 'id', 'account_first_admin' => 'singleton',
                'account_owned_session_permission' => 'user_id, permission', 'account_refresh_session' => 'id',
                'account_refresh_history' => 'session_id, revision', 'account_activation_grant' => 'sequence',
                'account_password_reset' => 'sequence'
            ] as $table => $order) {
                $columns = $table === 'account_role' ? 'id, name, revision, created_at, updated_at' : '*';
                $sql = 'SELECT '.$columns.' FROM '.$table.' ORDER BY '.$order;
                $expected = $source->query($sql)->fetchAll(PDO::FETCH_ASSOC);
                $defaults = match ($table) {
                    'account_user' => ['additional_role_id' => null],
                    'account_activation_grant' => ['bootstrap' => 0],
                    default => []
                };
                $expected = array_map(static fn (array $row): array => $row + $defaults, $expected);
                self::assertTrue($expected === $target->fetchAllAssociative($sql), $table);
            }
            self::assertSame(1, $target->fetchOne('SELECT COUNT(*) FROM account_role WHERE managed'));
            self::assertSame(0, $target->fetchOne('SELECT COUNT(*) FROM account_bootstrap_evidence'));
            $attempts = 'SELECT * FROM attempt ORDER BY bucket, at';
            self::assertTrue(new PDO('sqlite:'.$admission)->query($attempts)->fetchAll(PDO::FETCH_ASSOC)
                === $target->fetchAllAssociative($attempts), 'Admission attempts must match the snapshot exactly.');
            self::assertSame(8, $target->fetchOne("SELECT nextval(pg_get_serial_sequence('account_activation_grant', 'sequence'))"));
            self::assertSame(10, $target->fetchOne("SELECT nextval(pg_get_serial_sequence('account_password_reset', 'sequence'))"));
            self::assertSame(1, $this->import(self::ORIGIN, $account, $admission, $url));
            self::assertSame($before, array_map(static fn (string $path): string|false => hash_file('sha256', $path), $paths));
            $this->assertImportedAuthority($url);
            self::assertSame(5, $target->fetchOne('SELECT count(*) FROM attempt'));
            self::assertSame(0, $target->fetchOne('SELECT revoked FROM account_refresh_session WHERE id = ?', [$this->otherSession]));
        } finally {
            $target->close();
            $admin->executeStatement('DROP DATABASE '.$name);
            $admin->close();
        }
    }

    private function import(string $origin, string $account, string $admission, #[\SensitiveParameter] string $url): int
    {
        return new Process([
            PHP_BINARY, 'scripts/prepare-account.php', $origin, '--import-sqlite', $account, $admission
        ], dirname(__DIR__, 2), ['ACCOUNT_PRIVATE_DIR' => $this->directory, 'DATABASE_URL' => $url], timeout: 15)->run();
    }

    private function assertImportedAuthority(#[\SensitiveParameter] string $url): void
    {
        $app = require dirname(__DIR__, 2).'/bootstrap/app.php';
        $container = $app->getContainer();
        self::assertInstanceOf(Container::class, $container);
        $container['account.private_dir'] = $this->directory;
        $container['app.database_url'] = $url;
        $clock = $this->createStub(Clock::class);
        $clock->method('now')->willReturn($this->now);
        $container->set(Clock::class, static fn (): Clock => $clock);

        $connection = $container->get(Connection::class);
        try {
            $tokens = $container->get(SessionLifecycle::class)->refresh($this->refresh->toString())->getTokenSet();
            self::assertNotNull($tokens);
            self::assertSame($this->session, $tokens->getRefreshSessionId()->toString());
            $request = new ServerRequestFactory()->createServerRequest('GET', self::ORIGIN.'/api/v1/me', ['HTTPS' => 'on'])
                ->withHeader('Authorization', 'Bearer '.$tokens->getAccessToken()->toString());
            $principal = $app->handle($request);
            self::assertSame(200, $principal->getStatusCode());
            $data = json_decode((string) $principal->getBody(), true, 8, JSON_THROW_ON_ERROR)['data'];
            self::assertSame($this->user, $data['user_id']);
            self::assertContains('READ_OWN_SESSIONS', $data['permissions']);
            self::assertNotContains('DELETE_OWN_SESSIONS', $data['permissions']);
            self::assertContains('READ_ROLES', $data['permissions']);
            self::assertContains('READ_PERMISSIONS', $data['permissions']);

            $read = $request->withUri($request->getUri()->withPath('/api/v1/me/sessions'));
            self::assertSame(200, $app->handle($read)->getStatusCode());
            $revoke = $request->withMethod('DELETE')
                ->withUri($request->getUri()->withPath('/api/v1/me/sessions/'.$this->otherSession))
                ->withHeader('Origin', self::ORIGIN)->withHeader('Content-Type', 'application/json')
                ->withBody(new StreamFactory()->createStream('{}'));
            self::assertSame(403, $app->handle($revoke)->getStatusCode());

            self::assertFalse($container->get(PostgresLoginThrottle::class)->allows(EmailAddress::fromString(self::EMAIL)));
        } finally {
            $connection->close();
        }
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
        self::assertSame($this->user, $database->open()->fetchOne('SELECT user_id FROM account_first_admin'));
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
            static fn (): never => self::fail('An unsafe snapshot must not reach the destination.')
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
        $source->exec('PRAGMA user_version = 3');
        $role = RoleId::generate()->toString();
        $created = AccountRow::encodeTime($this->now->modify('-1 hour'));
        // Version 3 stored session timestamps with a numeric offset, unlike User and grant timestamps.
        $sessionFormat = 'Y-m-d\TH:i:s.uP';
        $signedIn = $this->now->modify('-30 minutes')->format($sessionFormat);
        $rotated = $this->now->modify('-2 minutes')->format($sessionFormat);
        $idle = $this->now->modify('+23 hours')->format($sessionFormat);
        $absolute = $this->now->modify('+47 hours')->format($sessionFormat);
        $source->prepare("INSERT INTO account_role VALUES (?, 'ROLE_SUPER_ADMIN', ?, ?, ?)")
            ->execute([$role, RoleRevision::initial()->toString(), $created, $created]);
        $source->prepare("INSERT INTO account_user VALUES (?, ?, ?, 'active', ?, ?, ?, 2, 3, 4, 5, ?)")
            ->execute([$this->user, self::EMAIL, self::EMAIL, $created, $created, password_hash(bin2hex(random_bytes(24)), PASSWORD_BCRYPT), $role]);
        $source->prepare("INSERT INTO account_user VALUES (?, ?, ?, 'pending', ?, ?, NULL, 2, 3, 4, 5, ?)")
            ->execute([
                UserId::generate()->toString(),
                'pending@example.test',
                'pending@example.test',
                $created,
                $created,
                $role
            ]);
        $source->prepare('INSERT INTO account_first_admin VALUES (1, ?)')->execute([$this->user]);
        $source->exec("DELETE FROM account_owned_session_permission WHERE permission = 'DELETE_OWN_SESSIONS'");
        $session = $source->prepare('INSERT INTO account_refresh_session VALUES (?, ?, ?, ?, ?, ?, ?, 2, 0, ?, 0)');
        $session->execute([$this->session, $this->user, $this->refresh->digest(), $signedIn, $rotated, $idle, $absolute, 1]);
        $session->execute([
            $this->otherSession, $this->user, hash('sha256', bin2hex(random_bytes(32))), $signedIn, $signedIn, $idle, $absolute, 0
        ]);
        $source->prepare('INSERT INTO account_refresh_history VALUES (?, 1, ?)')
            ->execute([$this->session, hash('sha256', bin2hex(random_bytes(32)))]);
        $this->seedGrants($source, $created, AccountRow::encodeTime($this->now->modify('+30 minutes')));

        $attempts = new PDO('sqlite:'.$admission);
        $attempts->exec('CREATE TABLE attempt (bucket TEXT NOT NULL, at INTEGER NOT NULL) STRICT');
        $key = hash_hkdf('sha256', $this->settings->tokenKey(), 32, 'slim/account/admission/v1');
        $bucket = hash_hmac('sha256', 'email:'.self::EMAIL, $key);
        $insert = $attempts->prepare('INSERT INTO attempt VALUES (?, ?)');
        for ($i = 1; $i <= 5; ++$i) {
            $insert->execute([$bucket, $this->now->getTimestamp() - $i]);
        }

        return [$account, $admission];
    }

    private function seedGrants(PDO $source, string $created, string $expires): void
    {
        $source->prepare("INSERT INTO account_activation_grant VALUES (7, ?, ?, ?, ?, ?, ?, NULL, 3, ?, ?,
            NULL, 'delivered', ?, NULL, NULL, NULL, 1, ?, ?, NULL)")->execute([
                ActivationGrantId::generate()->toString(), $this->user, ActivationOrigin::PRIVATE_INVITATION->value,
                hash('sha256', bin2hex(random_bytes(32))), $expires, $created,
                ActivationDeliveryId::generate()->toString(), self::EMAIL, $created, $created, $created
            ]);
        $reset = bin2hex(random_bytes(32));
        $key = hash_hkdf('sha256', $this->settings->deliveryKey(), 32, 'slim/account/password-reset/v1');
        $source->prepare("INSERT INTO account_password_reset VALUES (9, ?, ?, 2, 5, ?, ?, NULL, NULL, 0, ?, ?, ?,
            'pending', ?, NULL, NULL, NULL, 0, NULL, NULL, NULL)")->execute([
                PasswordResetGrantId::generate()->toString(), $this->user, hash('sha256', $reset), $expires,
                PasswordResetDeliveryId::generate()->toString(), self::EMAIL, new SodiumInvitationCipher($key)->encrypt($reset), $created
            ]);
    }
}
