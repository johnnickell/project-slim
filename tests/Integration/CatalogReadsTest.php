<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Adapter\Persistence\Account\AccountDatabase;
use App\Adapter\Persistence\Account\AccountSettings;
use App\Adapter\Persistence\Account\PostgresUsers;
use Doctrine\DBAL\Connection;
use Fight\AccessControl\Application\AccessControl\User\Authentication\UserAuthentication;
use Fight\AccessControl\Domain\AccessControl\Audit\AuditEvidence;
use Fight\AccessControl\Domain\AccessControl\Role\Event\CustomRoleRenamed;
use Fight\AccessControl\Domain\AccessControl\Role\Query\GetRoleById;
use Fight\AccessControl\Domain\AccessControl\Role\Query\ListRoles;
use Fight\AccessControl\Domain\AccessControl\Role\RoleId;
use Fight\AccessControl\Domain\AccessControl\Role\RoleRevision;
use Fight\AccessControl\Domain\AccessControl\User\Query\GetUserById;
use Fight\AccessControl\Domain\AccessControl\User\Query\ListUsers;
use Fight\AccessControl\Domain\AccessControl\User\Query\UserView;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\Common\Adapter\Messaging\Query\QueryPipeline;
use Fight\Common\Application\Error\Exception\ResourceNotFound;
use Fight\Common\Application\Messaging\Command\CommandBus;
use Fight\Common\Application\Messaging\Event\SynchronousEventDispatcher;
use Fight\Common\Application\Messaging\Query\QueryBus;
use Fight\Common\Application\Messaging\Query\QueryFilter;
use Fight\Common\Application\Service\Container;
use Fight\Common\Domain\Messaging\Query\QueryMessage;
use Fight\Common\Domain\Repository\Pagination;
use Fight\Common\Domain\Repository\ResultSet;
use Fight\Common\Domain\Utility\ClassName;
use SensitiveParameter;
use Slim\App;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Psr7\Factory\StreamFactory;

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
     * Checks live directory admission, safe output and paging over changing persisted data
     */
    public function testUsersDirectoryUsesFreshAdmissionAndReturnsOnlySafeFields(): void
    {
        [$app, $container] = $this->application();
        $connection = $container->get(Connection::class);
        $queryBus = $container->get(QueryBus::class);
        $userRepository = $container->get(PostgresUsers::class);
        $emptyUsers = $userRepository->getAll(Pagination::strict());
        self::assertSame([0, 0], [$emptyUsers->totalRecords(), $emptyUsers->count()]);
        $empty = $queryBus->fetch(new ListUsers(Pagination::strict()));
        self::assertInstanceOf(ResultSet::class, $empty);
        self::assertSame([0, 1, 0], [$empty->totalRecords(), $empty->totalPages(), $empty->count()]);

        $admin = '01000000-0000-4000-8000-000000000001';
        $peer = '01000000-0000-4000-8000-000000000002';
        $password = bin2hex(random_bytes(24));
        $this->seed($connection, $admin, $peer, password_hash($password, PASSWORD_BCRYPT));
        $typedPage = $queryBus->fetch(new ListUsers(Pagination::strict(1, 1, ['ID' => 'DESC'])));
        self::assertInstanceOf(ResultSet::class, $typedPage);
        $detailView = $queryBus->fetch(new GetUserById(UserId::fromString($peer)));
        self::assertInstanceOf(UserView::class, $detailView);
        self::assertEquals([$detailView], $typedPage->records()->toArray());

        $authentication = $container->get(UserAuthentication::class);
        $session = $authentication->login('reader@example.test', $password);
        $access = $session->getAccessToken()->toString();
        $underprivileged = $authentication->login('peer@example.test', $password)->getAccessToken()->toString();
        $connection->update('account_user', ['updated_at' => '2025-01-01T00:00:00.000000Z'], ['id' => $peer]);
        $list = '/api/v1/users';
        $detail = $list.'/'.$peer;
        $absent = $list.'/'.UserId::generate()->toString();
        foreach ([$list, $detail, $absent, $list.'/invalid'] as $path) {
            self::assertSame(['message' => 'Authentication required.'], $this->request($app, $path, 401));
            self::assertSame(['message' => 'Permission denied.'], $this->request($app, $path, 403, $underprivileged));
        }

        $peerView = [
            'user_id'    => $peer,
            'email'      => 'peer@example.test',
            'state'      => 'active',
            'roles'      => [['name' => 'ROLE_SUPER_ADMIN', 'managed' => true]],
            'created_at' => '2025-01-01T00:00:00+00:00',
            'updated_at' => '2025-01-01T00:00:00+00:00'
        ];
        self::assertSame($peerView, $this->request($app, $detail, 200, $access));
        self::assertSame(['message' => 'Resource not found.'], $this->request($app, $absent, 404, $access));
        $this->request($app, $list.'/invalid', 400, $access);
        $this->request($app, $detail.'?page=1', 403, $access);

        $invalidQueries = ['sort=Name', 'search=peer', 'filter=active', 'page=1&page=2', 'page=1001', 'per_page=101'];
        foreach ($invalidQueries as $invalid) {
            $this->request($app, $list.'?'.$invalid, 400, $access);
        }
        $createdPage = $this->request($app, $list.'?sort=Created&order=desc&per_page=1', 200, $access);
        self::assertSame($admin, $createdPage['records'][0]['user_id']);
        self::assertSame([
            'page' => 1, 'per_page' => 1, 'total_pages' => 2, 'total_records' => 2, 'records' => [$peerView]
        ], $this->request($app, $list.'?sort=ID&order=desc&per_page=1', 200, $access));

        $connection->update('account_user', ['created_at' => '2024-01-01T00:00:00.000000Z'], ['id' => $peer]);
        $updatedPage = $this->request($app, $list.'?per_page=1', 200, $access);
        self::assertSame($peer, $updatedPage['records'][0]['user_id']);
        $third = UserId::generate()->toString();
        $connection->executeStatement(
            'INSERT INTO account_user (id, email, canonical_email, state, created_at, updated_at,
                authentication_version, authentication_revision, assignment_revision, canonical_email_revision, role_id)
             SELECT ?, ?, ?, state, created_at, updated_at, authentication_version,
                authentication_revision, assignment_revision, canonical_email_revision, role_id
             FROM account_user WHERE id = ?',
            [$third, 'third@example.test', 'third@example.test', $admin]
        );
        $pastEnd = $userRepository->getAll(Pagination::strict(4, 1));
        self::assertSame([3, 0], [$pastEnd->totalRecords(), $pastEnd->count()]);
        self::assertSame([
            'page' => 4, 'per_page' => 1, 'total_pages' => 3, 'total_records' => 3, 'records' => []
        ], $this->request($app, $list.'?page=4&per_page=1', 200, $access));

        $connection->delete('account_catalog_read_grant', ['user_id' => $admin, 'permission' => 'READ_USERS']);
        self::assertSame(['message' => 'Permission denied.'], $this->request($app, $detail, 403, $access));
        $connection->update('account_refresh_session', ['revoked' => 1], [
            'id' => $session->getRefreshSessionId()->toString()
        ]);
        foreach ([$list, $detail] as $path) {
            self::assertSame(['message' => 'Authentication required.'], $this->request($app, $path, 401, $access));
        }
    }

    /**
     * Shows assigned labels with only READ_USERS and looks up each assigned Role once per request
     */
    public function testUsersDirectoryResolvesOnlyAssignedRolesForAUsersReader(): void
    {
        [$app, $container] = $this->application();
        $connection = $container->get(Connection::class);
        $admin = '01000000-0000-4000-8000-000000000001';
        $peer = '01000000-0000-4000-8000-000000000002';
        $password = bin2hex(random_bytes(24));
        $this->seed($connection, $admin, $peer, password_hash($password, PASSWORD_BCRYPT));
        $session = $container->get(UserAuthentication::class)->login('reader@example.test', $password);
        $access = $session->getAccessToken()->toString();
        $connection->delete('account_catalog_read_grant', ['user_id' => $admin, 'permission' => 'READ_ROLES']);
        $connection->delete('account_catalog_read_grant', ['user_id' => $admin, 'permission' => 'READ_PERMISSIONS']);

        $lookups = [];
        $roleUnavailable = false;
        $observer = $this->createStub(QueryFilter::class);
        $observer->method('process')->willReturnCallback(static function (
            QueryMessage $message,
            callable $next
        ) use (
            &$lookups,
            &$roleUnavailable
        ): void {
            $query = $message->payload();
            if ($query instanceof GetRoleById) {
                $roleId = $query->getRoleId()->toString();
                $lookups[] = $roleId;
                if ($roleUnavailable && $roleId === self::ALPHA_ROLE) {
                    throw new ResourceNotFound('The assigned Role is unavailable.');
                }
            } elseif ($query instanceof ListRoles) {
                self::fail('Directory presentation must not load the Role catalog.');
            }
            $next($message);
        });
        /** @var QueryPipeline $pipeline */
        $pipeline = $container->get(QueryBus::class);
        $pipeline->addFilter($observer);

        $this->request($app, '/api/v1/roles', 403, $access);
        $this->request($app, '/api/v1/roles/'.self::ADMIN_ROLE, 403, $access);
        $managed = [['name' => 'ROLE_SUPER_ADMIN', 'managed' => true]];
        $page = $this->request($app, '/api/v1/users', 200, $access);
        self::assertSame([$managed, $managed], array_column($page['records'], 'roles'));
        self::assertSame([self::ADMIN_ROLE], $lookups);

        $connection->update('account_user', ['role_id' => self::ALPHA_ROLE], ['id' => $peer]);
        $lookups = [];
        $custom = [['name' => 'ROLE_ALPHA', 'managed' => false]];
        $page = $this->request($app, '/api/v1/users', 200, $access);
        self::assertSame([$managed, $custom], array_column($page['records'], 'roles'));
        self::assertSame([self::ADMIN_ROLE, self::ALPHA_ROLE], $lookups);
        $detail = $this->request($app, '/api/v1/users/'.$peer, 200, $access);
        self::assertSame($custom, $detail['roles']);
        self::assertSame([self::ADMIN_ROLE, self::ALPHA_ROLE, self::ALPHA_ROLE], $lookups);

        // The database forbids dangling assignments; simulate a Role disappearing after the User read.
        $roleUnavailable = true;
        self::assertNull($this->request($app, '/api/v1/users', 500, $access));
        self::assertNull($this->request($app, '/api/v1/users/'.$peer, 500, $access));
    }

    /**
     * Checks the routed contract with live sessions, explicit grants and changed committed catalog contents
     */
    public function testCatalogContract(): void
    {
        [$app, $container] = $this->application();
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
        $permissionsById = $this->request($app, $permissions.'?sort=ID&order=desc&per_page=1', 200, $access);
        self::assertSame('READ_USERS', $permissionsById['records'][0]['name']);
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
        self::assertSame(4, $this->request($app, $permissions, 200, $access)['total_records']);
        $connection->executeStatement('DELETE FROM account_permission');
        self::assertSame(['page' => 1, 'per_page' => 25, 'total_pages' => 1, 'total_records' => 0, 'records' => []], $this->request($app, $permissions, 200, $access));

        $connection->update('account_refresh_session', ['revoked' => 1], ['id' => $session->getRefreshSessionId()->toString()]);
        self::assertSame(['message' => 'Authentication required.'], $this->request($app, $permissions, 401, $access));
    }

    /**
     * Applies confirmed Role intent and rejects stale or ineligible intent without a committed change
     */
    public function testCustomRoleDefinitionWrites(): void
    {
        [$app, $container] = $this->application();
        $connection = $container->get(Connection::class);
        $admin = UserId::generate()->toString();
        $peer = UserId::generate()->toString();
        $password = bin2hex(random_bytes(24));
        $this->seed($connection, $admin, $peer, password_hash($password, PASSWORD_BCRYPT));
        $authentication = $container->get(UserAuthentication::class);
        $session = $authentication->login('reader@example.test', $password);
        $access = $session->getAccessToken()->toString();
        $peerAccess = $authentication->login('peer@example.test', $password)->getAccessToken()->toString();
        $roles = '/api/v1/roles';
        $create = ['name' => 'ROLE_CUSTOM'];
        $connection->insert('account_catalog_read_grant', ['user_id' => $peer, 'permission' => 'READ_ROLES']);
        $this->request($app, $roles, 200, $peerAccess);
        $this->request($app, $roles, 403, $peerAccess, 'POST', $create);
        $this->request($app, $roles, 401, null, 'POST', $create);
        $this->request($app, $roles, 400, $access, 'POST', ['name' => 'Invalid']);
        self::assertFalse($connection->fetchOne('SELECT id FROM account_role WHERE name = ?', [$create['name']]));

        // Creation does not require read admission.
        $connection->delete('account_catalog_read_grant', ['user_id' => $admin, 'permission' => 'READ_ROLES']);
        $this->request($app, $roles, 403, $access);
        $created = $this->request($app, $roles, 201, $access, 'POST', $create);
        self::assertSame(['role_id'], array_keys($created));
        $id = $created['role_id'];
        $role = $roles.'/'.$id;
        $revision = $connection->fetchOne('SELECT revision FROM account_role WHERE id = ?', [$id]);
        self::assertTrue(RoleRevision::fromString($revision)->isInitial());
        $this->request($app, $roles, 409, $access, 'POST', $create);

        $rename = ['name' => 'ROLE_RENAMED', 'expected_revision' => $revision];
        $renamed = $this->request($app, $role, 200, $access, 'PATCH', $rename);
        $current = RoleRevision::fromString($revision)->next()->toString();
        self::assertSame(
            ['role_id' => $id, 'name' => 'ROLE_RENAMED', 'managed' => false, 'revision' => $current],
            $renamed
        );
        $this->request($app, $role, 409, $access, 'PATCH', ['name' => 'ROLE_STALE', 'expected_revision' => $revision]);
        $this->request($app, $role, 409, $access, 'DELETE', ['expected_revision' => $revision, 'confirm' => true]);
        $this->request($app, $role, 400, $access, 'DELETE', ['expected_revision' => $current, 'confirm' => false]);
        self::assertSame('ROLE_RENAMED', $connection->fetchOne('SELECT name FROM account_role WHERE id = ?', [$id]));
        self::assertSame($current, $connection->fetchOne('SELECT revision FROM account_role WHERE id = ?', [$id]));

        $managedRevision = $connection->fetchOne('SELECT revision FROM account_role WHERE id = ?', [self::ADMIN_ROLE]);
        $this->request($app, $roles.'/'.self::ADMIN_ROLE, 409, $access, 'DELETE', [
            'expected_revision' => $managedRevision, 'confirm' => true
        ]);
        $this->request($app, $roles.'/'.RoleId::generate()->toString(), 404, $access, 'PATCH', $rename);

        $connection->delete('account_role_write_grant', ['user_id' => $admin, 'permission' => 'UPDATE_ROLES']);
        $this->request($app, $role, 403, $access, 'PATCH', ['name' => 'ROLE_DENIED', 'expected_revision' => $current]);
        $connection->update('account_refresh_session', ['revoked' => 1], [
            'id' => $session->getRefreshSessionId()->toString()
        ]);
        $confirmedRemoval = ['expected_revision' => $current, 'confirm' => true];
        $this->request($app, $role, 401, $access, 'DELETE', $confirmedRemoval);
        self::assertSame($current, $connection->fetchOne('SELECT revision FROM account_role WHERE id = ?', [$id]));
        $fresh = $authentication->login('reader@example.test', $password)->getAccessToken()->toString();
        self::assertNull($this->request($app, $role, 200, $fresh, 'DELETE', $confirmedRemoval));
        self::assertFalse($connection->fetchOne('SELECT id FROM account_role WHERE id = ?', [$id]));
        self::assertSame($id, $connection->fetchOne('SELECT id FROM account_retired_role WHERE id = ?', [$id]));
        $this->assertRoleEvidence($connection, $admin, $id, [
            'role.created' => [null, $revision],
            'role.renamed' => [$revision, $current],
            'role.removed' => [$current, null]
        ]);
    }

    /**
     * Checks confirmed membership changes, exact outcomes and safe refusals against committed storage
     */
    public function testCustomRolePermissionWrites(): void
    {
        [$app, $container] = $this->application();
        $connection = $container->get(Connection::class);
        $admin = UserId::generate()->toString();
        $peer = UserId::generate()->toString();
        $password = bin2hex(random_bytes(24));
        $revision = $this->seed($connection, $admin, $peer, password_hash($password, PASSWORD_BCRYPT));
        $authentication = $container->get(UserAuthentication::class);
        $session = $authentication->login('reader@example.test', $password);
        $access = $session->getAccessToken()->toString();
        $peerAccess = $authentication->login('peer@example.test', $password)->getAccessToken()->toString();
        $roles = '/api/v1/roles/';
        $path = $roles.self::ALPHA_ROLE.'/permissions/';
        $held = $path.self::READ_OWN_SESSIONS;
        $intent = ['confirm' => true, 'expected_revision' => $revision];
        $grantName = 'MANAGE_ROLE_PERMISSIONS';

        $connection->insert('account_catalog_read_grant', ['user_id' => $peer, 'permission' => 'READ_ROLES']);
        $this->request($app, $roles.self::ALPHA_ROLE, 200, $peerAccess);
        $this->request($app, $held, 403, $peerAccess, 'DELETE', $intent);
        $this->request($app, $held, 401, null, 'DELETE', $intent);
        $this->request($app, $held, 400, $access, 'DELETE', ['confirm' => true]);
        $this->request($app, $held, 400, $access, 'DELETE', ['confirm' => false, 'expected_revision' => $revision]);
        $this->request($app, $path.'invalid', 400, $access, 'PUT', $intent);
        $this->request($app, $path.RoleId::generate()->toString(), 404, $access, 'PUT', $intent);
        $this->request($app, $path.self::READ_ROLES, 409, $access, 'PUT', $intent);
        $managed = $this->request($app, $roles.self::ADMIN_ROLE, 200, $access);
        $this->request($app, $roles.self::ADMIN_ROLE.'/permissions/'.self::READ_OWN_SESSIONS, 409, $access, 'PUT', [
            'confirm' => true, 'expected_revision' => $managed['revision']
        ]);
        $absent = $roles.RoleId::generate()->toString().'/permissions/'.self::READ_OWN_SESSIONS;
        $this->request($app, $absent, 404, $access, 'PUT', $intent);
        self::assertSame([$revision, [self::READ_OWN_SESSIONS]], $this->permissionState($connection));

        $successor = RoleRevision::fromString($revision)->next()->toString();
        self::assertSame(['revision' => $revision], $this->request($app, $held, 200, $access, 'PUT', $intent));
        self::assertSame(['revision' => $successor], $this->request($app, $held, 200, $access, 'DELETE', $intent));
        $this->request($app, $held, 409, $access, 'PUT', $intent);
        $this->request($app, $held, 409, $access, 'DELETE', $intent);
        self::assertSame([$successor, []], $this->permissionState($connection));
        $intent['expected_revision'] = $successor;
        self::assertSame(['revision' => $successor], $this->request($app, $held, 200, $access, 'DELETE', $intent));

        $connection->delete('account_role_write_grant', ['user_id' => $admin, 'permission' => $grantName]);
        $this->request($app, $held, 403, $access, 'PUT', $intent);
        $connection->insert('account_role_write_grant', ['user_id' => $admin, 'permission' => $grantName]);
        $connection->update('account_refresh_session', ['revoked' => 1], [
            'id' => $session->getRefreshSessionId()->toString()
        ]);
        $this->request($app, $held, 401, $access, 'PUT', $intent);
        self::assertSame([$successor, []], $this->permissionState($connection));

        $fresh = $authentication->login('reader@example.test', $password)->getAccessToken()->toString();
        $connection->delete('account_catalog_read_grant', ['user_id' => $admin]);
        $this->request($app, $roles.self::ALPHA_ROLE, 403, $fresh);
        $granted = RoleRevision::fromString($successor)->next()->toString();
        self::assertSame(['revision' => $granted], $this->request($app, $held, 200, $fresh, 'PUT', $intent));
        self::assertSame([$granted, [self::READ_OWN_SESSIONS]], $this->permissionState($connection));
        $this->assertRoleEvidence($connection, $admin, self::ALPHA_ROLE, [
            'role.permission_revoked' => [$revision, $successor],
            'role.permission_granted' => [$successor, $granted]
        ], self::READ_OWN_SESSIONS);
    }

    /**
     * Refuses denied and invalid writes before they need the writer fence or command bus
     */
    public function testRefusedMatchedWritesDoNotNeedTheWriterFence(): void
    {
        [$app, $container] = $this->application();
        $connection = $container->get(Connection::class);
        $password = bin2hex(random_bytes(24));
        $revision = $this->seed(
            $connection,
            UserId::generate()->toString(),
            UserId::generate()->toString(),
            password_hash($password, PASSWORD_BCRYPT)
        );
        $authentication = $container->get(UserAuthentication::class);
        $access = $authentication->login('reader@example.test', $password)->getAccessToken()->toString();
        $peer = $authentication->login('peer@example.test', $password)->getAccessToken()->toString();
        $commandBus = $this->createMock(CommandBus::class);
        $commandBus->expects(self::never())->method('execute');
        $container->set(CommandBus::class, static fn (): CommandBus => $commandBus);
        $role = '/api/v1/roles/'.self::ALPHA_ROLE;
        $permission = $role.'/permissions/'.self::READ_OWN_SESSIONS;

        $writer = $container->get(AccountDatabase::class)->open();
        $writer->beginTransaction();
        try {
            $writer->executeStatement('LOCK TABLE account_write_fence IN EXCLUSIVE MODE');
            $this->request($app, '/api/v1/roles', 403, $peer, 'POST', ['name' => 'ROLE_VALID']);
            $this->request($app, '/api/v1/roles', 403, $peer, 'POST', ['name' => false]);
            $this->request($app, '/api/v1/roles', 400, $access, 'POST', ['name' => 'ROLE_'.str_repeat('A', 251)]);
            $this->request($app, '/api/v1/roles', 400, $access, 'POST', ['name' => 'ROLE_UNSUPPORTED1']);
            $this->request($app, $role, 400, $access, 'PATCH', ['name' => 'ROLE_VALID', 'expected_revision' => true]);
            $this->request($app, $role, 400, $access, 'DELETE', [
                'expected_revision' => $revision, 'confirm' => 'true'
            ]);
            $this->request($app, $permission, 400, $access, 'PUT', [
                'expected_revision' => $revision, 'confirm' => false
            ]);
            $this->request($app, $permission, 400, $access, 'DELETE', [
                'expected_revision' => $revision, 'extra' => true
            ]);
            $this->request($app, $role.'/permissions/invalid', 400, $access, 'PUT', [
                'expected_revision' => $revision, 'confirm' => true
            ]);
        } finally {
            $writer->rollBack();
            $writer->close();
        }
        self::assertFalse($connection->isTransactionActive());
    }

    /**
     * Returns this command's committed revision even if a later write wins before the response
     */
    public function testRenameDoesNotReturnALaterRevision(): void
    {
        [$app, $container] = $this->application();
        $connection = $container->get(Connection::class);
        $password = bin2hex(random_bytes(24));
        $revision = $this->seed(
            $connection,
            UserId::generate()->toString(),
            UserId::generate()->toString(),
            password_hash($password, PASSWORD_BCRYPT)
        );
        $access = $container->get(UserAuthentication::class)->login('reader@example.test', $password)
            ->getAccessToken()->toString();
        $ownRevision = RoleRevision::fromString($revision)->next();
        $laterRevision = $ownRevision->next()->toString();
        $eventDispatcher = $container->get(SynchronousEventDispatcher::class);
        $eventDispatcher->addHandler(ClassName::underscore(CustomRoleRenamed::class), static function () use (
            $connection,
            $ownRevision,
            $laterRevision
        ): void {
            self::assertFalse($connection->isTransactionActive());
            self::assertSame(1, $connection->update('account_role', [
                'name'     => 'ROLE_LATER',
                'revision' => $laterRevision
            ], ['id' => self::ALPHA_ROLE, 'revision' => $ownRevision->toString()]));
        });
        $response = $this->request($app, '/api/v1/roles/'.self::ALPHA_ROLE, 200, $access, 'PATCH', [
            'name'              => 'ROLE_FIRST',
            'expected_revision' => $revision
        ]);

        self::assertSame([
            'role_id'  => self::ALPHA_ROLE,
            'name'     => 'ROLE_FIRST',
            'managed'  => false,
            'revision' => $ownRevision->toString()
        ], $response);
        self::assertSame($laterRevision, $connection->fetchOne('SELECT revision FROM account_role WHERE id = ?', [
            self::ALPHA_ROLE
        ]));
    }

    /**
     * Rolls back a real membership change when PostgreSQL refuses the required audit insert
     */
    public function testAuditStorageFailureRollsBackRoleAndMembership(): void
    {
        [$app, $container] = $this->application();
        $connection = $container->get(Connection::class);
        $password = bin2hex(random_bytes(24));
        $revision = $this->seed(
            $connection,
            UserId::generate()->toString(),
            UserId::generate()->toString(),
            password_hash($password, PASSWORD_BCRYPT)
        );
        $access = $container->get(UserAuthentication::class)->login('reader@example.test', $password)
            ->getAccessToken()->toString();
        $connection->executeStatement('ALTER TABLE account_role_audit ADD CHECK (false)');
        $path = '/api/v1/roles/'.self::ALPHA_ROLE.'/permissions/'.self::READ_OWN_SESSIONS;
        self::assertNull($this->request($app, $path, 500, $access, 'DELETE', [
            'expected_revision' => $revision, 'confirm' => true
        ]));
        self::assertSame([$revision, [self::READ_OWN_SESSIONS]], $this->permissionState($connection));
        self::assertSame(0, $connection->fetchOne('SELECT count(*) FROM account_role_audit'));
    }

    /**
     * Checks the package facts in committed storage without trusting the HTTP projection
     *
     * @phpstan-param array<string, array{?string, ?string}> $expected
     */
    private function assertRoleEvidence(
        Connection $connection,
        string $actor,
        string $role,
        array $expected,
        ?string $permission = null
    ): void {
        $records = $connection->fetchAllAssociative('SELECT id, evidence FROM account_role_audit');
        self::assertCount(count($expected), $records);
        foreach ($records as $record) {
            $data = json_decode($record['evidence'], true, 8, JSON_THROW_ON_ERROR);
            $evidence = AuditEvidence::fromArray($data);
            self::assertEquals($data, $evidence->toArray());
            self::assertSame($record['id'], $data['id']);
            self::assertEquals(['kind' => 'user', 'id' => $actor], $data['actor']);
            self::assertEquals(['kind' => 'role', 'id' => $role], $data['subject']);
            self::assertNotNull($evidence->getCorrelation());
            $action = $data['action'];
            self::assertArrayHasKey($action, $expected);
            $revisions = $permission === null ? $data['facts'] : $data['facts']['revisions'];
            self::assertSame($expected[$action], [$revisions['before'], $revisions['after']]);
            if ($permission !== null) {
                self::assertSame($permission, $data['facts']['permission_id']);
            }
            unset($expected[$action]);
        }
    }

    /**
     * Reads the committed Role revision and membership without using the response projection
     *
     * @return array{mixed, list<mixed>}
     */
    private function permissionState(Connection $connection): array
    {
        return [
            $connection->fetchOne('SELECT revision FROM account_role WHERE id = ?', [self::ALPHA_ROLE]),
            $connection->fetchFirstColumn('SELECT permission_id FROM account_role_permission WHERE role_id = ?
                                           ORDER BY permission_id', [self::ALPHA_ROLE])
        ];
    }

    /**
     * Configures Slim with a prepared, isolated PostgreSQL fixture
     *
     * @return array{App<Container>, Container}
     */
    private function application(): array
    {
        $database = $this->postgres();
        AccountSettings::prepare($this->directory, self::ORIGIN);
        $app = require dirname(__DIR__, 2).'/bootstrap/app.php';
        $container = $app->getContainer();
        self::assertInstanceOf(Container::class, $container);
        $container['account.private_dir'] = $this->directory;
        $container->set(AccountDatabase::class, static fn (): AccountDatabase => $database);

        return [$app, $container];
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
     * @phpstan-param array<string, mixed> $body
     *
     * @phpstan-return array<string, mixed>|null
     */
    private function request(
        App $app,
        string $path,
        int $status,
        #[SensitiveParameter] ?string $bearer = null,
        string $method = 'GET',
        array $body = []
    ): ?array {
        $request = new ServerRequestFactory()->createServerRequest($method, self::ORIGIN.$path, ['HTTPS' => 'on']);
        if ($method !== 'GET') {
            $request = $request->withHeader('Origin', self::ORIGIN)->withHeader('Content-Type', 'application/json')
                ->withBody(new StreamFactory()->createStream(json_encode($body, JSON_THROW_ON_ERROR)));
        }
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

        $envelope = json_decode((string) $response->getBody(), true, 8, JSON_THROW_ON_ERROR);
        if ($status === 500) {
            self::assertSame('error', $envelope['status']);
            self::assertSame('Internal server error.', $envelope['message']);
        }

        return $envelope['data'] ?? null;
    }
}
