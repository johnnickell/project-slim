<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Adapter\Persistence\Account\AccountDatabase;
use App\Adapter\Persistence\Account\AccountMigrations;
use App\Adapter\Persistence\Account\AccountRow;
use App\Adapter\Persistence\Account\AccountSettings;
use App\Adapter\Persistence\Migration\PostgresMigrations;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Tools\DsnParser;
use Doctrine\Migrations\Configuration\Connection\ExistingConnection;
use Doctrine\Migrations\Configuration\Migration\ConfigurationArray;
use Doctrine\Migrations\DependencyFactory;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\ActivationDeliveryId;
use Fight\AccessControl\Domain\AccessControl\RefreshSession\RefreshSessionId;
use Fight\AccessControl\Domain\AccessControl\Role\RoleId;
use Fight\AccessControl\Domain\AccessControl\Role\RoleRevision;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\Common\Adapter\Auth\Security\JwtEncoder;
use Fight\Common\Application\Service\Container;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Slim\Psr7\Factory\ServerRequestFactory;
use Symfony\Component\Process\Process;

/**
 * Class AccountMigrationsTest
 */
final class AccountMigrationsTest extends TestCase
{
    private const string ORIGIN = 'https://migrations.example.test';
    private const string VERSION_PREFIX = 'App\\Adapter\\Persistence\\Migration\\Version0000';

    private const array SQL = [
        'account', 'account-ready', 'catalog', 'custom-roles', 'role-audit', 'users-directory', 'account-audit',
        'bootstrap', 'invitation-admission'
    ];
    private Connection $admin;
    private Connection $connection;
    private string $name;
    private string $url;
    private string $directory;

    /**
     * @inheritDoc
     */
    protected function setUp(): void
    {
        $host = gethostbyname('postgres_test');
        self::assertNotFalse(filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4));
        $prefix = 'postgresql://slim_test:fixture-only@'.$host.':5432/';
        $parser = new DsnParser(['postgresql' => 'pdo_pgsql']);
        $this->admin = DriverManager::getConnection($parser->parse($prefix.'slim_test'));
        $this->name = 'slim_migrations_'.bin2hex(random_bytes(8));
        $this->admin->executeStatement('CREATE DATABASE '.$this->name);
        $this->url = $prefix.$this->name.'?sslmode=disable';
        $this->connection = DriverManager::getConnection($parser->parse($this->url));
        $this->directory = sys_get_temp_dir().'/'.$this->name;
        mkdir($this->directory, 0700);
    }

    /**
     * @inheritDoc
     */
    protected function tearDown(): void
    {
        $this->connection->close();
        $this->admin->executeStatement('DROP DATABASE '.$this->name);
        $this->admin->close();
        foreach (glob($this->directory.'/*') ?: [] as $path) {
            unlink($path);
        }

        rmdir($this->directory);
    }

    /**
     * Records committed history once for a newly prepared database
     */
    public function testFreshPreparationRecordsEveryVersionAndCanBeRepeated(): void
    {
        $process = $this->prepare();
        self::assertSame(0, $process->getExitCode(), $process->getErrorOutput());
        $history = $this->history();
        $versions = array_map(static fn (int $version): string => self::VERSION_PREFIX.$version, range(1, 8));
        self::assertSame($versions, array_column($history, 'version'));
        $opened = AccountDatabase::configured($this->url)->open();
        self::assertSame(8, $opened->fetchOne('SELECT version FROM account_schema'));
        $opened->close();
        self::assertSame(0, $this->prepare()->getExitCode());
        self::assertSame($history, $this->history());
    }

    /**
     * Closes setup without changing a lone ordinary User or creating bootstrap records
     */
    public function testNativeBootstrapRefusesAnExistingOrdinaryUser(): void
    {
        self::assertSame(0, $this->prepare()->getExitCode());
        $role = RoleId::generate()->toString();
        $now = AccountRow::encodeTime(new DateTimeImmutable());
        $this->connection->executeStatement(
            'INSERT INTO account_role (id, name, revision, created_at, updated_at, managed)
             VALUES (?, ?, ?, ?, ?, FALSE)',
            [$role, 'ROLE_ORDINARY', RoleRevision::initial()->toString(), $now, $now]
        );
        $this->connection->executeStatement(
            'INSERT INTO account_user (id, email, canonical_email, state, created_at, updated_at, password_hash,
                 authentication_version, authentication_revision, assignment_revision, canonical_email_revision,
                 role_id)
             VALUES (?, ?, ?, ?, ?, ?, ?, 1, 0, 0, 0, ?)',
            [
                UserId::generate()->toString(), 'ordinary@example.test', 'ordinary@example.test', 'active',
                $now, $now, password_hash('synthetic fixture', PASSWORD_DEFAULT), $role
            ]
        );
        $before = $this->accountRows();

        $refused = $this->console('access:bootstrap:admin', 'admin@example.test', '--confirm');

        self::assertSame(1, $refused->getExitCode(), $refused->getOutput().$refused->getErrorOutput());
        self::assertStringContainsString('Bootstrap setup is closed.', $refused->getOutput());
        self::assertSame($before, $this->accountRows());
        self::assertSame(0, $this->connection->fetchOne('SELECT count(*) FROM account_bootstrap_evidence'));
    }

    /**
     * Lists commands and shows their syntax without database configuration
     */
    public function testNativeBootstrapHelpShowsOperatorSyntaxWithoutDatabase(): void
    {
        $console = static fn (string ...$arguments): Process => new Process(
            ['./bin/console', ...$arguments],
            dirname(__DIR__, 2),
            ['DATABASE_URL' => false]
        );
        $list = $console('list');
        self::assertSame(0, $list->run(), $list->getErrorOutput());
        $usages = [
            'admin'      => ['EMAIL --confirm'],
            'invitation' => ['USER_ID', 'USER_ID retry DELIVERY_ID --confirm', 'USER_ID resend DELIVERY_ID --confirm'],
            'deliver'    => ['DELIVERY_ID --confirm']
        ];
        foreach ($usages as $entry => $examples) {
            $command = 'access:bootstrap:'.$entry;
            self::assertStringContainsString($command, $list->getOutput());
            $help = $console('help', $command);
            self::assertSame(0, $help->run(), $help->getErrorOutput());
            foreach ($examples as $example) {
                self::assertStringContainsString($command.' '.$example."\n", $help->getOutput());
            }
        }
    }

    /**
     * Prepares, inspects and delivers exactly one local invitation and keeps setup closed after deletion
     */
    public function testNativeBootstrapCommitsBeforeDeliveryAndPermanentlyClosesSetup(): void
    {
        self::assertSame(0, $this->prepare()->getExitCode());
        $email = 'admin@example.com';
        $invalidInputs = [
            [[$email], 'requires --confirm'],
            [['--confirm'], 'give one mailbox'],
            [[$email, 'another@example.test', '--confirm'], 'give one mailbox'],
            [['not-a-mailbox', '--confirm'], 'Enter a valid mailbox address.']
        ];
        foreach ($invalidInputs as [$arguments, $guidance]) {
            $refused = $this->console('access:bootstrap:admin', ...$arguments);
            $message = $refused->getOutput().$refused->getErrorOutput();
            self::assertSame(2, $refused->getExitCode());
            self::assertStringContainsString($guidance, $message);
            self::assertStringNotContainsString($email, $message);
            self::assertStringNotContainsString('another@example.test', $message);
            self::assertStringNotContainsString('not-a-mailbox', $message);
        }
        self::assertSame(0, $this->connection->fetchOne('SELECT count(*) FROM account_user'));
        self::assertSame(0, $this->connection->fetchOne('SELECT count(*) FROM account_bootstrap_evidence'));

        $setup = $this->console('access:bootstrap:admin', $email, '--confirm');
        self::assertSame(0, $setup->getExitCode(), $setup->getOutput());
        self::assertStringContainsString('Pending Super Admin prepared.', $setup->getOutput());
        self::assertStringNotContainsString($email, $setup->getOutput());
        $evidence = $this->connection->fetchAssociative('SELECT * FROM account_bootstrap_evidence');
        self::assertIsArray($evidence);
        $user = $evidence['user_id'];
        $delivery = $evidence['activation_delivery_id'];
        self::assertIsString($user);
        self::assertIsString($delivery);
        self::assertStringContainsString('Bootstrap User ID: '.$user, $setup->getOutput());
        self::assertSame('00000000-0000-0000-0000-000000000000', $evidence['system_id']);
        self::assertSame(['ROLE_SUPER_ADMIN', 'ROLE_USER'], $this->connection->fetchFirstColumn(
            'SELECT r.name FROM account_user u JOIN account_role r ON r.id IN (u.role_id, u.additional_role_id)
             WHERE u.id = ? AND u.state = ? AND r.managed ORDER BY r.name',
            [$user, 'pending_activation']
        ));
        self::assertSame(1, $this->connection->fetchOne(
            'SELECT count(*) FROM account_activation_grant WHERE user_id = ? AND delivery_id = ? AND bootstrap = 1
             AND expires_at::timestamptz - due_at::timestamptz = interval \'7 days\'',
            [$user, $delivery]
        ));
        self::assertSame([], glob($this->directory.'/*.eml'));

        foreach ([$email, 'another@example.test'] as $refusedEmail) {
            $again = $this->console('access:bootstrap:admin', $refusedEmail, '--confirm');
            self::assertSame(1, $again->getExitCode());
            self::assertStringContainsString('Bootstrap setup is closed.', $again->getOutput());
            self::assertStringNotContainsString($refusedEmail, $again->getOutput());
        }
        $status = $this->console('access:bootstrap:invitation', $user);
        self::assertSame(0, $status->getExitCode(), $status->getOutput());
        self::assertStringContainsString('Delivery ID: '.$delivery, $status->getOutput());
        self::assertStringContainsString('Delivery status: pending', $status->getOutput());
        self::assertStringContainsString('not a historical bootstrap receipt', $status->getOutput());
        self::assertStringNotContainsString($email, $status->getOutput());
        $staleId = ActivationDeliveryId::generate()->toString();
        $stale = $this->console('access:bootstrap:deliver', $staleId, '--confirm');
        self::assertSame(1, $stale->getExitCode());
        $stale = $this->console('access:bootstrap:invitation', $user, 'retry', $staleId, '--confirm');
        self::assertSame(1, $stale->getExitCode());
        self::assertStringContainsString('exact invitation generation', $stale->getOutput());
        self::assertSame(2, $this->console('access:bootstrap:deliver', $delivery)->getExitCode());
        self::assertSame([], glob($this->directory.'/*.eml'));

        $deliver = $this->console('access:bootstrap:deliver', $delivery, '--confirm');
        self::assertSame(0, $deliver->getExitCode(), $deliver->getOutput());
        $status = $this->console('access:bootstrap:invitation', $user);
        self::assertStringContainsString('Delivery status: delivered', $status->getOutput());
        $capture = $this->directory.'/'.$delivery.'.eml';
        self::assertSame([$capture], glob($this->directory.'/*.eml'));
        self::assertSame(0600, fileperms($capture) & 0777);
        self::assertSame(1, $this->connection->fetchOne('SELECT count(*) FROM account_activation_grant'));

        $dependentTables = [
            'account_owned_session_permission', 'account_catalog_read_grant', 'account_role_write_grant',
            'account_activation_grant'
        ];
        foreach ($dependentTables as $table) {
            $this->connection->delete($table, ['user_id' => $user]);
        }
        $this->connection->delete('account_user', ['id' => $user]);
        $this->connection->executeStatement('DELETE FROM account_role');
        self::assertSame(1, $this->console('access:bootstrap:admin', $email, '--confirm')->getExitCode());
        self::assertSame($evidence, $this->connection->fetchAssociative('SELECT * FROM account_bootstrap_evidence'));
        self::assertSame(0, $this->connection->fetchOne('SELECT count(*) FROM account_user'));
    }

    /**
     * Adopts shipped schemas, keeps prior table identities, and never fills missing grants
     */
    #[DataProvider('priorVersions')]
    public function testAdoptionPreservesPersistedAuthority(int $previous, bool $tracked = false): void
    {
        $this->legacy($previous);
        $user = UserId::generate()->toString();
        $role = RoleId::generate()->toString();
        $session = RefreshSessionId::generate()->toString();
        $now = new DateTimeImmutable();
        $this->seed($user, $role, $session, $now);
        $before = $this->accountRows();
        $table = $this->connection->fetchOne("SELECT 'account_user'::regclass::oid");
        if ($previous >= 4) {
            $auditTable = $previous >= 6 ? 'account_audit' : 'account_role_audit';
            $auditId = UserId::generate()->toString();
            $this->connection->insert($auditTable, [
                'id' => $auditId, 'evidence' => json_encode(['id' => $auditId], JSON_THROW_ON_ERROR)
            ]);
            $auditBefore = $this->connection->fetchAllAssociative('SELECT * FROM '.$auditTable);
            $auditOid = $this->connection->fetchOne('SELECT ?::regclass::oid', [$auditTable]);
        }
        if ($tracked) {
            $storage = PostgresMigrations::forConnection($this->connection)->getMetadataStorage();
            $storage->ensureInitialized();
            for ($version = 1; $version <= $previous; ++$version) {
                $this->connection->insert('doctrine_migration_versions', ['version' => self::VERSION_PREFIX.$version]);
            }
            self::assertFalse(AccountMigrations::isCurrent($this->connection));
        } else {
            self::assertSame(1, $this->prepare()->getExitCode());
            $this->assertNoHistory();
        }

        $process = $tracked ? $this->prepare() : $this->prepare('--baseline');
        self::assertSame(0, $process->getExitCode(), $process->getErrorOutput());
        self::assertSame($table, $this->connection->fetchOne("SELECT 'account_user'::regclass::oid"));
        $before[1][0]['additional_role_id'] = null;
        $before[4][0]['bootstrap'] = 0;
        self::assertSame($before, $this->accountRows());
        self::assertSame(0, $this->connection->fetchOne('SELECT count(*) FROM account_bootstrap_evidence'));
        self::assertSame($previous, $this->connection->fetchOne(
            'SELECT count(*) FROM doctrine_migration_versions WHERE execution_time IS NULL'
        ));
        self::assertCount(8, $this->history());
        self::assertSame(0, $this->connection->fetchOne('SELECT count(*) FROM account_invitation_grant'));
        if (isset($auditBefore, $auditOid)) {
            self::assertSame($auditOid, $this->connection->fetchOne("SELECT 'account_audit'::regclass::oid"));
            self::assertSame($auditBefore, $this->connection->fetchAllAssociative('SELECT * FROM account_audit'));
            self::assertNull($this->connection->fetchOne("SELECT to_regclass('account_role_audit')"));
        }
        $this->assertAuthority($user, $session, $now);
    }

    /**
     * Lists released schemas with catalog and Role grants
     *
     * @return iterable<array{0: int, 1?: bool}>
     */
    public static function priorVersions(): iterable
    {
        yield 'upgrade schema 3' => [3];
        yield 'upgrade schema 4' => [4];
        yield 'upgrade untracked schema 5' => [5];
        yield 'upgrade tracked schema 5' => [5, true];
        yield 'upgrade untracked schema 6' => [6];
        yield 'upgrade tracked schema 6' => [6, true];
        yield 'upgrade tracked schema 7' => [7, true];
    }

    /**
     * Adopts the two oldest shipped schema prefixes without replaying them
     */
    #[DataProvider('oldestVersions')]
    public function testOldestSchemasCanAdoptTheirKnownPrefix(int $previous): void
    {
        $this->legacy($previous);
        $process = $this->prepare('--baseline');
        self::assertSame(0, $process->getExitCode(), $process->getErrorOutput());
        self::assertSame($previous, $this->connection->fetchOne(
            'SELECT count(*) FROM doctrine_migration_versions WHERE execution_time IS NULL'
        ));
    }

    /**
     * Lists the two pre-Role-management schemas
     *
     * @return iterable<array{int}>
     */
    public static function oldestVersions(): iterable
    {
        yield [1];
        yield [2];
    }

    /**
     * Rejects unexpected catalog drift before recording any history
     */
    #[DataProvider('drift')]
    public function testDriftRefusesBaseline(string $sql, string $category): void
    {
        $this->legacy(5);
        $this->connection->executeStatement($sql);

        $process = $this->prepare('--baseline');

        self::assertSame(1, $process->getExitCode());
        self::assertStringContainsString('Unexpected PostgreSQL schema drift:', $process->getErrorOutput());
        self::assertStringContainsString($category, $process->getErrorOutput());
        $this->assertNoHistory();
    }

    /**
     * Lists ordinary schema edits the marker alone would miss
     *
     * @return iterable<array{string, string}>
     */
    public static function drift(): iterable
    {
        yield 'extra table' => ['CREATE TABLE extra (id integer)', 'relations'];
        yield 'missing column' => ['ALTER TABLE attempt DROP COLUMN at CASCADE', 'columns'];
        yield 'missing check' => [
            'ALTER TABLE account_first_admin DROP CONSTRAINT account_first_admin_singleton_check', 'constraints'
        ];
        yield 'missing index' => ['DROP INDEX attempt_expiry', 'indexes'];
        yield 'changed function' => ['ALTER FUNCTION grant_first_admin_sessions() IMMUTABLE', 'functions'];
        yield 'disabled trigger' => [
            'ALTER TABLE account_first_admin DISABLE TRIGGER account_first_admin_owned_session_permissions', 'triggers'
        ];
    }

    /**
     * Rolls back earlier pending DDL and the adopted history when a later change conflicts with existing data
     */
    #[DataProvider('historyStates')]
    public function testMigrationErrorRollsBackTheSchemaAndHistory(bool $tracked): void
    {
        $this->legacy(3);
        $history = [];
        if ($tracked) {
            $configuration = new ConfigurationArray([]);
            $factory = DependencyFactory::fromConnection($configuration, new ExistingConnection($this->connection));
            $factory->getMetadataStorage()->ensureInitialized();
            foreach (range(1, 3) as $version) {
                $this->connection->insert('doctrine_migration_versions', ['version' => self::VERSION_PREFIX.$version]);
            }

            $history = $this->history();
        }

        $this->connection->executeStatement("INSERT INTO account_permission (id, name, tier, managed)
            VALUES ('fixture', 'READ_USERS', 'SUPER_ADMIN_ONLY', FALSE)");
        $before = $this->connection->fetchAllAssociative('SELECT * FROM account_permission ORDER BY id');

        $process = $tracked ? $this->prepare() : $this->prepare('--baseline');

        self::assertSame(1, $process->getExitCode());
        self::assertStringContainsString('SQLSTATE 23505', $process->getErrorOutput());
        self::assertSame(3, $this->connection->fetchOne('SELECT version FROM account_schema'));
        self::assertNull($this->connection->fetchOne("SELECT to_regclass('account_role_audit')"));
        $permissions = $this->connection->fetchAllAssociative('SELECT * FROM account_permission ORDER BY id');
        self::assertSame($before, $permissions);
        if ($tracked) {
            self::assertSame($history, $this->history());
        } else {
            $this->assertNoHistory();
        }
    }

    /**
     * Lists untracked and already tracked histories for rollback verification
     *
     * @return iterable<array{bool}>
     */
    public static function historyStates(): iterable
    {
        yield 'baseline' => [false];
        yield 'existing history' => [true];
    }

    /**
     * Refuses startup on unrecorded storage without changing the marker or creating history
     */
    public function testStartupDoesNotAdoptStorage(): void
    {
        $this->legacy(6);
        try {
            AccountDatabase::configured($this->url)->open()->close();
            self::fail('Startup must not accept unrecorded history.');
        } catch (RuntimeException $failure) {
            self::assertStringContainsString('not prepared', $failure->getMessage());
        }

        self::assertSame(6, $this->connection->fetchOne('SELECT version FROM account_schema'));
        $this->assertNoHistory();
    }

    /**
     * Refuses an incomplete recorded history without repairing or rerunning it
     */
    public function testMismatchedHistoryIsNotHealed(): void
    {
        self::assertSame(0, $this->prepare()->getExitCode());
        $this->connection->executeStatement('DELETE FROM doctrine_migration_versions
            WHERE version = (SELECT MAX(version) FROM doctrine_migration_versions)');
        $before = $this->history();

        $process = $this->prepare();

        self::assertSame(1, $process->getExitCode());
        self::assertStringContainsString('history does not match', $process->getErrorOutput());
        self::assertSame($before, $this->history());
    }

    /**
     * Asserts no history table was committed
     */
    private function assertNoHistory(): void
    {
        self::assertNull($this->connection->fetchOne("SELECT to_regclass('doctrine_migration_versions')"));
    }

    /**
     * Loads the released DDL without recording history, as old Slim did
     */
    private function legacy(int $version): void
    {
        AccountSettings::prepare($this->directory, self::ORIGIN);
        foreach (array_slice(self::SQL, 0, $version + 1) as $name) {
            $sql = file_get_contents(dirname(__DIR__, 2).'/migrations/postgresql-'.$name.'.sql');
            self::assertIsString($sql);
            $this->connection->executeStatement($sql);
        }
    }

    /**
     * Creates a real session and synthesizes a first admin with intentionally limited grants
     */
    private function seed(string $user, string $role, string $session, DateTimeImmutable $now): void
    {
        $today = AccountRow::encodeTime($now);
        $tomorrow = AccountRow::encodeTime($now->modify('+1 day'));
        $this->connection->executeStatement(
            "INSERT INTO account_role (id, name, revision, created_at, updated_at, managed)
                VALUES (?, 'ROLE_SUPER_ADMIN', ?, ?, ?, TRUE)",
            [$role, RoleRevision::initial()->toString(), $today, $today]
        );
        $this->connection->executeStatement(
            "INSERT INTO account_user VALUES (?, ?, ?, 'active', ?, ?, ?, 1, 0, 0, 0, ?)",
            [
                $user, 'fixture@example.test', 'fixture@example.test', $today, $today,
                password_hash('synthetic fixture', PASSWORD_DEFAULT), $role
            ]
        );
        $this->connection->insert('account_first_admin', ['singleton' => 1, 'user_id' => $user]);
        $this->connection->executeStatement("DELETE FROM account_catalog_read_grant WHERE permission <> 'READ_ROLES'");
        $this->connection->executeStatement('DELETE FROM account_role_write_grant');
        $this->connection->executeStatement(
            'INSERT INTO account_refresh_session VALUES (?, ?, ?, ?, ?, ?, ?, 1, 0, 0, 0)',
            [$session, $user, str_repeat('b', 64), $today, $today, $tomorrow, $tomorrow]
        );
        $this->connection->executeStatement(
            "INSERT INTO account_activation_grant
                (id, user_id, origin, digest, expires_at, revision, delivery_id, email, status, due_at, attempts)
                VALUES (?, ?, 'private_invitation', ?, ?, 0, ?, 'fixture@example.test', 'pending', ?, 0)",
            [
                UserId::generate()->toString(), $user, str_repeat('a', 64), $tomorrow,
                UserId::generate()->toString(), $today
            ]
        );
    }

    /**
     * Reads identities and grants before or after adoption, without going through readiness
     *
     * @return list<list<array<string, mixed>>>
     */
    private function accountRows(): array
    {
        $tables = [
            'account_role', 'account_user', 'account_first_admin', 'account_refresh_session',
            'account_activation_grant', 'account_owned_session_permission', 'account_catalog_read_grant',
            'account_role_write_grant'
        ];

        $rows = [];
        foreach ($tables as $table) {
            $rows[] = $this->connection->fetchAllAssociative('SELECT * FROM '.$table.' ORDER BY 1, 2');
        }

        return $rows;
    }

    /**
     * Exercises real route admission with a token for exactly the persisted session
     */
    private function assertAuthority(string $user, string $session, DateTimeImmutable $now): void
    {
        $app = require dirname(__DIR__, 2).'/bootstrap/app.php';
        $container = $app->getContainer();
        self::assertInstanceOf(Container::class, $container);
        $container['account.private_dir'] = $this->directory;
        $container['app.database_url'] = $this->url;
        $token = new JwtEncoder($container->get('account.jwt_key'))->encode([
            'auth_version' => 1, 'sub' => $user, 'sid' => $session, 'type' => 'access', 'iat' => $now->getTimestamp()
        ], $now->modify('+15 minutes'));
        $connection = $container->get(Connection::class);
        try {
            foreach (['/api/v1/roles' => 200, '/api/v1/users' => 403] as $path => $status) {
                $request = new ServerRequestFactory()->createServerRequest(
                    'GET',
                    self::ORIGIN.$path,
                    ['HTTPS' => 'on']
                );
                $response = $app->handle($request->withHeader('Authorization', 'Bearer '.$token));
                self::assertSame($status, $response->getStatusCode(), $path);
            }
        } finally {
            $connection->close();
        }
    }

    /**
     * Returns the stored Doctrine history
     *
     * @return list<array<string, mixed>>
     */
    private function history(): array
    {
        return $this->connection->fetchAllAssociative('SELECT * FROM doctrine_migration_versions ORDER BY version');
    }

    /**
     * Runs the native account console against the same private store with file delivery
     */
    private function console(string ...$arguments): Process
    {
        $process = new Process(['./bin/console', ...$arguments], dirname(__DIR__, 2), [
            'DATABASE_URL'             => $this->url,
            'ACCOUNT_PRIVATE_DIR'      => $this->directory,
            'ACCOUNT_MAIL_CAPTURE_DIR' => $this->directory,
            'MAILER_DSN'               => false,
            'PROJECT_SLIM_TASK'        => false,
            'TEST_DATABASE_URL'        => false
        ]);
        $process->run();

        return $process;
    }

    /**
     * Runs the real operator command against the disposable database
     */
    private function prepare(string ...$arguments): Process
    {
        $process = new Process([
            PHP_BINARY, 'scripts/prepare-account.php', self::ORIGIN, ...$arguments
        ], dirname(__DIR__, 2), ['ACCOUNT_PRIVATE_DIR' => $this->directory, 'DATABASE_URL' => $this->url]);
        $process->run();

        return $process;
    }
}
