<?php

declare(strict_types=1);

namespace Tests\Unit\Adapter\Http;

use App\Adapter\Http\Api\V1\Permission\GetPermissionAction;
use App\Adapter\Http\Api\V1\Permission\ListPermissionsAction;
use App\Adapter\Http\Api\V1\Role\GetRoleAction;
use App\Adapter\Http\Api\V1\Role\GetRoleMembershipAction;
use App\Adapter\Http\Api\V1\Role\ListRolesAction;
use App\Adapter\Http\Api\V1\User\GetUserAction;
use App\Adapter\Http\Api\V1\User\ListUsersAction;
use App\Adapter\Http\Attribute\OpenApiOperation;
use App\Adapter\Http\Attribute\OpenApiResponse;
use App\Adapter\Http\Responder\Api\V1\AccountResponder;
use App\Adapter\Http\Responder\Api\V1\CatalogResponder;
use App\Adapter\Http\Responder\Api\V1\UserDirectoryResponder;
use App\Application\Account\AccountPrincipal;
use App\Application\Account\CatalogReads;
use App\Application\Account\DirectoryUser;
use App\Application\Account\GetRoleMembership;
use App\Application\Account\RoleMembership;
use App\Domain\Account\User\Query\GetDirectoryUser;
use App\Domain\Account\User\Query\ListDirectoryUsers;
use DateTimeImmutable;
use Fight\AccessControl\Domain\AccessControl\Permission\PermissionId;
use Fight\AccessControl\Domain\AccessControl\Permission\PermissionName;
use Fight\AccessControl\Domain\AccessControl\Permission\PermissionTier;
use Fight\AccessControl\Domain\AccessControl\Permission\Query\GetPermissionById;
use Fight\AccessControl\Domain\AccessControl\Permission\Query\ListPermissions;
use Fight\AccessControl\Domain\AccessControl\Permission\Query\PermissionView;
use Fight\AccessControl\Domain\AccessControl\RefreshSession\RefreshSessionId;
use Fight\AccessControl\Domain\AccessControl\Role\Query\GetRoleById;
use Fight\AccessControl\Domain\AccessControl\Role\Query\ListRoles;
use Fight\AccessControl\Domain\AccessControl\Role\Query\RoleView;
use Fight\AccessControl\Domain\AccessControl\Role\RoleId;
use Fight\AccessControl\Domain\AccessControl\Role\RoleName;
use Fight\AccessControl\Domain\AccessControl\Role\RoleRevision;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\AccessControl\Domain\AccessControl\User\UserState;
use Fight\Common\Adapter\Http\Error\SafeHttpFailure;
use Fight\Common\Adapter\Http\Psr17\JSendResponseFactory;
use Fight\Common\Application\Messaging\Query\QueryBus;
use Fight\Common\Domain\Collection\ArrayList;
use Fight\Common\Domain\Messaging\Query\Query;
use Fight\Common\Domain\Repository\Pagination;
use Fight\Common\Domain\Repository\ResultSet;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use Slim\Factory\AppFactory;
use Slim\Psr7\Factory\ResponseFactory;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Psr7\Factory\StreamFactory;

/**
 * Class CatalogActionTest
 */
final class CatalogActionTest extends TestCase
{
    private const string ACTOR = '07e382af-6057-4fb5-9016-fbddff21fc40';
    private const string ROLE = '07e382af-6057-4fb5-9016-fbddff21fc41';
    private const string PERMISSION = '07e382af-6057-4fb5-9016-fbddff21fc42';
    private const string REVISION = '07e382af-6057-4fb5-9016-fbddff21fc43:2';

    /**
     * Maps admitted inputs to the intended query and explicit no-store representation
     *
     * @param list<string>         $grants
     * @param array<string, mixed> $data
     */
    #[DataProvider('catalogResponses')]
    public function testCatalogResponse(
        string $route,
        string $path,
        string $action,
        array $grants,
        Query $expectedQuery,
        mixed $result,
        array $data
    ): void {
        $bus = $this->createMock(QueryBus::class);
        $bus->expects(self::once())->method('fetch')->with($expectedQuery)->willReturn($result);
        $isDirectory = $action === GetUserAction::class || $action === ListUsersAction::class;
        $accountResponder = new AccountResponder(new JSendResponseFactory(new ResponseFactory(), new StreamFactory()));
        $responder = $isDirectory ? new UserDirectoryResponder($accountResponder) : self::responder();
        $entry = new $action(new CatalogReads($bus), $responder);
        $app = AppFactory::create(new ResponseFactory());
        $app->get($route, $entry->handle(...));
        $response = $app->handle(new ServerRequestFactory()->createServerRequest('GET', $path)
            ->withAttribute(AccountPrincipal::class, self::actor($grants)));

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('no-store', $response->getHeaderLine('Cache-Control'));
        self::assertSame(['status' => 'success', 'data' => $data], json_decode(
            (string) $response->getBody(),
            true,
            flags: JSON_THROW_ON_ERROR
        ));
        if ($isDirectory) {
            self::assertDirectoryContract($action, $data, $response->getStatusCode());
        }
    }

    /**
     * Supplies each distinct catalog interaction and its grant, query and wire data
     *
     * @return iterable<string, array{string, string, class-string, list<string>, Query, mixed, array<string, mixed>}>
     */
    public static function catalogResponses(): iterable
    {
        $roleId = RoleId::fromString(self::ROLE);
        $permissionId = PermissionId::fromString(self::PERMISSION);
        $revision = RoleRevision::fromString(self::REVISION);
        $role = new RoleView($roleId, RoleName::fromString('ROLE_READER'), false, [$permissionId], $revision);
        $permission = new PermissionView($permissionId, PermissionName::fromString('READ_ROLES'), PermissionTier::ADMIN_SAFE, true);
        $roleData = ['role_id' => self::ROLE, 'name' => 'ROLE_READER', 'managed' => false, 'revision' => self::REVISION];
        $permissionData = ['permission_id' => self::PERMISSION, 'name' => 'READ_ROLES', 'tier' => 'ADMIN_SAFE', 'managed' => true];
        $page = ['page' => 2, 'per_page' => 1, 'total_pages' => 4, 'total_records' => 4];

        yield 'roles page' => [
            '/roles', '/roles?page=2&per_page=1&sort=ID&order=desc', ListRolesAction::class, ['READ_ROLES'],
            new ListRoles(Pagination::strict(2, 1, ['ID' => 'DESC'])), ResultSet::strict(2, 1, 4, ArrayList::of()->replace([$role])),
            $page + ['records' => [$roleData]]
        ];
        yield 'permissions page' => [
            '/permissions', '/permissions?page=2&per_page=1', ListPermissionsAction::class, ['READ_PERMISSIONS'],
            new ListPermissions(Pagination::strict(2, 1, ['Name' => 'ASC'])), ResultSet::strict(2, 1, 4, ArrayList::of()->replace([$permission])),
            $page + ['records' => [$permissionData]]
        ];
        yield 'role without membership' => [
            '/roles/{roleId}', '/roles/'.self::ROLE, GetRoleAction::class, ['READ_ROLES'],
            new GetRoleById($roleId), $role, $roleData
        ];
        yield 'permission detail' => [
            '/permissions/{permissionId}', '/permissions/'.self::PERMISSION, GetPermissionAction::class, ['READ_PERMISSIONS'],
            new GetPermissionById($permissionId), $permission, $permissionData
        ];
        $userId = UserId::fromString(self::ACTOR);
        $timestamp = new DateTimeImmutable('2025-06-07T08:09:10+00:00');
        $user = new DirectoryUser(
            $userId,
            'directory@example.test',
            UserState::ACTIVE,
            RoleName::fromString('ROLE_READER'),
            false,
            $timestamp,
            $timestamp
        );
        $userData = [
            'user_id'    => self::ACTOR,
            'email'      => 'directory@example.test',
            'state'      => 'active',
            'roles'      => [['name' => 'ROLE_READER', 'managed' => false]],
            'created_at' => '2025-06-07T08:09:10+00:00',
            'updated_at' => '2025-06-07T08:09:10+00:00'
        ];
        yield 'users page' => [
            '/users', '/users?page=2&per_page=1', ListUsersAction::class, ['READ_USERS'],
            new ListDirectoryUsers(Pagination::strict(2, 1, ['Created' => 'ASC'])),
            ResultSet::strict(2, 1, 4, ArrayList::of()->replace([$user])),
            $page + ['records' => [$userData]]
        ];
        yield 'user detail' => [
            '/users/{userId}', '/users/'.self::ACTOR, GetUserAction::class, ['READ_USERS'],
            new GetDirectoryUser($userId), $user, $userData
        ];
        yield 'role membership' => [
            '/roles/{roleId}/permissions', '/roles/'.self::ROLE.'/permissions', GetRoleMembershipAction::class, ['READ_ROLES', 'READ_PERMISSIONS'],
            new GetRoleMembership($roleId), new RoleMembership($roleId, $revision, [$permission]),
            ['role_id' => self::ROLE, 'revision' => self::REVISION, 'permissions' => [$permissionData]]
        ];
    }

    /**
     * Compares the safe output to the Action's paired description
     *
     * @phpstan-param class-string $action
     * @phpstan-param array<string, mixed> $data
     */
    private static function assertDirectoryContract(string $action, array $data, int $status): void
    {
        $attributes = new ReflectionMethod($action, 'handle')->getAttributes(OpenApiOperation::class);
        self::assertCount(1, $attributes);
        $operation = $attributes[0]->newInstance();
        $list = $action === ListUsersAction::class;
        self::assertSame('bearer', $operation->security);
        self::assertSame([], $operation->bodyProperties);
        self::assertSame($list ? [] : ['userId'], $operation->uuidPathParameters);
        self::assertSame($list ? ['page', 'per_page', 'sort', 'order'] : [], array_keys($operation->queryParameters));
        $matches = [];
        $responder = new ReflectionMethod($operation->responder, 'respond');
        foreach ($responder->getAttributes(OpenApiResponse::class) as $item) {
            $description = $item->newInstance();
            if ($description->operationId === $operation->operationId) {
                $matches[] = $description;
            }
        }
        self::assertCount(1, $matches);
        self::assertSame($status, $matches[0]->status);
        self::assertSame(array_keys($data), $matches[0]->successData['required']);
        self::assertStringContainsString('WWW-Authenticate: Bearer', $matches[0]->failures[401]);
    }

    /**
     * Rejects a noncanonical path target before dispatch
     */
    public function testRejectsInvalidTarget(): void
    {
        $bus = $this->createMock(QueryBus::class);
        $bus->expects(self::never())->method('fetch');
        $app = AppFactory::create(new ResponseFactory());
        $app->get('/roles/{roleId}', new GetRoleAction(new CatalogReads($bus), self::responder())->handle(...));
        $this->expectException(SafeHttpFailure::class);

        $app->handle(new ServerRequestFactory()->createServerRequest('GET', '/roles/not-an-id')
            ->withAttribute(AccountPrincipal::class, self::actor(['READ_ROLES'])));
    }

    /**
     * Supplies an already-admitted synthetic actor at the Action seam
     *
     * @param list<string> $grants
     */
    private static function actor(array $grants): AccountPrincipal
    {
        return new AccountPrincipal(UserId::fromString(self::ACTOR), RefreshSessionId::fromString(self::ACTOR), [
            'user_id' => self::ACTOR, 'email' => 'catalog@example.test', 'roles' => [], 'permissions' => $grants
        ]);
    }

    /**
     * Builds the catalog response encoder
     */
    private static function responder(): CatalogResponder
    {
        return new CatalogResponder(new AccountResponder(new JSendResponseFactory(new ResponseFactory(), new StreamFactory())));
    }
}
