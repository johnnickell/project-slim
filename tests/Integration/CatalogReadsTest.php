<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Adapter\Persistence\Account\AccountDatabase;
use App\Adapter\Persistence\Account\AccountSettings;
use Doctrine\DBAL\Connection;
use Fight\AccessControl\Application\AccessControl\User\Authentication\UserAuthentication;
use Fight\AccessControl\Domain\AccessControl\Role\Query\ListRoles;
use Fight\AccessControl\Domain\AccessControl\Role\RoleRevision;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\Common\Application\Messaging\Query\QueryBus;
use Fight\Common\Application\Service\Container;
use Fight\Common\Domain\Repository\Pagination;
use Fight\Common\Domain\Repository\ResultSet;
use SensitiveParameter;
use Slim\App;
use Slim\Psr7\Factory\ServerRequestFactory;

/**
 * Class CatalogReadsTest
 */
final class CatalogReadsTest extends PostgresTestCase
{
    private const string ORIGIN = 'https://preview.example.test';
    private const string ADMIN_ROLE = '07e382af-6057-4fb5-9016-fbddff21fc40';
    private const string ALPHA_ROLE = '07e382af-6057-4fb5-9016-fbddff21fc41';
    private const string ZETA_ROLE = '07e382af-6057-4fb5-9016-fbddff21fc42';
    private const string READ_ROLES = '07e382af-6057-4fb5-9016-fbddff21fc83';
    private const string READ_OWN_SESSIONS = '07e382af-6057-4fb5-9016-fbddff21fc81';
    private string $directory;

    /**
     * @inheritDoc
     */
    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/slim-catalog-'.bin2hex(random_bytes(16));
        mkdir($this->directory, 0700);
    }

    /**
     * @inheritDoc
     */
    protected function tearDown(): void
    {
        foreach (glob($this->directory.'/*') ?: [] as $file) {
            unlink($file);
        }

        rmdir($this->directory);
        parent::tearDown();
    }

    /**
     * Checks the routed contract with live sessions, explicit grants and changed committed catalog contents
     */
    public function testCatalogContract(): void
    {
        $database = $this->postgres();
        AccountSettings::prepare($this->directory, self::ORIGIN);
        $app = require dirname(__DIR__, 2).'/bootstrap/app.php';
        $container = $app->getContainer();
        self::assertInstanceOf(Container::class, $container);
        $container['account.private_dir'] = $this->directory;
        $container->set(AccountDatabase::class, static fn (): AccountDatabase => $database);
        $connection = $container->get(Connection::class);
        $emptyRoles = $container->get(QueryBus::class)->fetch(new ListRoles(Pagination::strict()));
        self::assertInstanceOf(ResultSet::class, $emptyRoles);
        self::assertSame([0, 1, 0], [$emptyRoles->totalRecords(), $emptyRoles->totalPages(), $emptyRoles->count()]);
        $admin = UserId::generate()->toString();
        $peer = UserId::generate()->toString();
        $password = bin2hex(random_bytes(24));
        $revision = $this->seed($connection, $admin, $peer, password_hash($password, PASSWORD_BCRYPT));
        $authentication = $container->get(UserAuthentication::class);
        $session = $authentication->login('reader@example.test', $password);
        $access = $session->getAccessToken()->toString();
        $unprivileged = $authentication->login('peer@example.test', $password)->getAccessToken()->toString();
        $roles = '/api/v1/roles';
        $permissions = '/api/v1/permissions';
        $role = $roles.'/'.self::ALPHA_ROLE;
        $membership = $role.'/permissions';
        $permission = $permissions.'/'.self::READ_ROLES;

        foreach ([$roles, $role, $membership, $permissions, $permission] as $path) {
            $anonymous = $this->request($app, $path, 401);
            self::assertSame(['message' => 'Authentication required.'], $anonymous);
            self::assertSame(['message' => 'Permission denied.'], $this->request($app, $path, 403, $unprivileged));
        }

        $roleView = ['role_id' => self::ALPHA_ROLE, 'name' => 'ROLE_ALPHA', 'managed' => false, 'revision' => $revision];
        $permissionView = ['permission_id' => self::READ_ROLES, 'name' => 'READ_ROLES', 'tier' => 'SUPER_ADMIN_ONLY', 'managed' => true];
        self::assertSame($roleView, $this->request($app, $role, 200, $access));
        self::assertSame($permissionView, $this->request($app, $permission, 200, $access));
        self::assertSame([
            'role_id' => self::ALPHA_ROLE, 'revision' => $revision, 'permissions' => [[
                'permission_id' => self::READ_OWN_SESSIONS, 'name' => 'READ_OWN_SESSIONS', 'tier' => 'ADMIN_SAFE', 'managed' => true
            ]]
        ], $this->request($app, $membership, 200, $access));
        self::assertSame([], $this->request($app, $roles.'/'.self::ADMIN_ROLE.'/permissions', 200, $access)['permissions']);
        self::assertSame(['message' => 'Resource not found.'], $this->request($app, $roles.'/'.self::READ_ROLES, 404, $access));

        self::assertSame([
            'page' => 1, 'per_page' => 1, 'total_pages' => 3, 'total_records' => 3, 'records' => [$roleView]
        ], $this->request($app, $roles.'?per_page=1', 200, $access));
        self::assertSame(self::ZETA_ROLE, $this->request($app, $roles.'?sort=ID&order=desc&per_page=1', 200, $access)['records'][0]['role_id']);
        self::assertSame(self::ADMIN_ROLE, $this->request($app, $roles.'?page=2&sort=Created&order=desc&per_page=1', 200, $access)['records'][0]['role_id']);
        self::assertSame(['page' => 4, 'per_page' => 1, 'total_pages' => 3, 'total_records' => 3, 'records' => []], $this->request($app, $roles.'?page=4&per_page=1', 200, $access));
        self::assertSame('DELETE_OWN_SESSIONS', $this->request($app, $permissions.'?per_page=1', 200, $access)['records'][0]['name']);
        self::assertSame('READ_PERMISSIONS', $this->request($app, $permissions.'?sort=ID&order=desc&per_page=1', 200, $access)['records'][0]['name']);
        self::assertSame('READ_OWN_SESSIONS', $this->request($app, $permissions.'?sort=Created&order=desc&per_page=1', 200, $access)['records'][0]['name']);
        self::assertSame([], $this->request($app, $permissions.'?page=1000', 200, $access)['records']);

        $this->request($app, $roles.'?search=alpha', 400, $access);
        $this->request($app, $permissions.'?filter=managed', 400, $access);
        $this->request($app, $roles.'?page=0', 403, $unprivileged);
        $this->request($app, $roles.'/not-a-valid-id', 400, $access);

        $connection->delete('account_role', ['id' => self::ZETA_ROLE]);
        self::assertSame(2, $this->request($app, $roles, 200, $access)['total_records']);
        $connection->delete('account_catalog_read_grant', ['user_id' => $admin, 'permission' => 'READ_PERMISSIONS']);
        $this->request($app, $roles, 200, $access);
        $this->request($app, $permissions, 403, $access);
        $this->request($app, $membership, 403, $access);
        $connection->insert('account_catalog_read_grant', ['user_id' => $admin, 'permission' => 'READ_PERMISSIONS']);
        $connection->delete('account_catalog_read_grant', ['user_id' => $admin, 'permission' => 'READ_ROLES']);
        $this->request($app, $roles, 403, $access);
        $this->request($app, $membership, 403, $access);
        $connection->delete('account_role_permission', ['role_id' => self::ALPHA_ROLE]);
        $connection->delete('account_permission', ['id' => self::READ_ROLES]);
        self::assertSame(3, $this->request($app, $permissions, 200, $access)['total_records']);
        $connection->executeStatement('DELETE FROM account_permission');
        self::assertSame(['page' => 1, 'per_page' => 25, 'total_pages' => 1, 'total_records' => 0, 'records' => []], $this->request($app, $permissions, 200, $access));

        $connection->update('account_refresh_session', ['revoked' => 1], ['id' => $session->getRefreshSessionId()->toString()]);
        self::assertSame(['message' => 'Authentication required.'], $this->request($app, $permissions, 401, $access));
    }

    /**
     * Seeds tied creation times and two synthetic accounts sharing a Role, not direct grants
     */
    private function seed(Connection $connection, string $admin, string $peer, #[SensitiveParameter] string $hash): string
    {
        $created = '2025-01-01T00:00:00.000000Z';
        $revision = RoleRevision::initial()->toString();
        foreach ([self::ADMIN_ROLE => 'ROLE_SUPER_ADMIN', self::ALPHA_ROLE => 'ROLE_ALPHA', self::ZETA_ROLE => 'ROLE_ZETA'] as $id => $name) {
            $connection->insert('account_role', [
                'id' => $id, 'name' => $name, 'managed' => $id === self::ADMIN_ROLE ? 'true' : 'false',
                'revision' => $id === self::ALPHA_ROLE ? $revision : RoleRevision::initial()->toString(),
                'created_at' => $id === self::ZETA_ROLE ? '2025-02-01T00:00:00.000000Z' : $created,
                'updated_at' => '2025-02-01T00:00:00.000000Z'
            ]);
        }

        foreach ([$admin => 'reader@example.test', $peer => 'peer@example.test'] as $id => $email) {
            $connection->insert('account_user', [
                'id' => $id, 'email' => $email, 'canonical_email' => $email, 'state' => 'active',
                'created_at' => $created, 'updated_at' => $created, 'password_hash' => $hash, 'authentication_version' => 1,
                'authentication_revision' => 1, 'assignment_revision' => 1, 'canonical_email_revision' => 1,
                'role_id' => self::ADMIN_ROLE
            ]);
        }

        $connection->insert('account_first_admin', ['singleton' => 1, 'user_id' => $admin]);
        $connection->insert('account_role_permission', ['role_id' => self::ALPHA_ROLE, 'permission_id' => self::READ_OWN_SESSIONS]);

        return $revision;
    }

    /**
     * Exercises the actual Slim app with the documented HTTPS request metadata
     *
     * @phpstan-param App<Container> $app
     * @phpstan-return array<string, mixed>
     */
    private function request(App $app, string $path, int $status, #[SensitiveParameter] ?string $bearer = null): array
    {
        $request = new ServerRequestFactory()->createServerRequest('GET', self::ORIGIN.$path, ['HTTPS' => 'on']);
        if ($bearer !== null) {
            $request = $request->withHeader('Authorization', 'Bearer '.$bearer);
        }

        $response = $app->handle($request);
        self::assertSame($status, $response->getStatusCode(), $path);
        self::assertSame('no-store', $response->getHeaderLine('Cache-Control'));
        self::assertSame([], $response->getHeader('Set-Cookie'));
        if ($status === 401) {
            self::assertSame('Bearer', $response->getHeaderLine('WWW-Authenticate'));
        }

        return json_decode((string) $response->getBody(), true, 8, JSON_THROW_ON_ERROR)['data'];
    }
}
