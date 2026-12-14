<?php

declare(strict_types=1);

namespace Tests\Unit\Application\Account;

use App\Application\Account\AccountPrincipal;
use App\Application\Account\CatalogReads;
use App\Application\Account\GetRoleMembership;
use Fight\AccessControl\Domain\AccessControl\Permission\PermissionId;
use Fight\AccessControl\Domain\AccessControl\Permission\Query\GetPermissionById;
use Fight\AccessControl\Domain\AccessControl\Permission\Query\ListPermissions;
use Fight\AccessControl\Domain\AccessControl\RefreshSession\RefreshSessionId;
use Fight\AccessControl\Domain\AccessControl\Role\Query\GetRoleById;
use Fight\AccessControl\Domain\AccessControl\Role\Query\ListRoles;
use Fight\AccessControl\Domain\AccessControl\Role\RoleId;
use Fight\AccessControl\Domain\AccessControl\User\Query\GetUserById;
use Fight\AccessControl\Domain\AccessControl\User\Query\ListUsers;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\Common\Application\Error\Exception\AuthenticationRequired;
use Fight\Common\Application\Error\Exception\PermissionDenied;
use Fight\Common\Application\Messaging\Query\QueryBus;
use Fight\Common\Domain\Messaging\Query\Query;
use Fight\Common\Domain\Repository\Pagination;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Class CatalogReadsTest
 */
final class CatalogReadsTest extends TestCase
{
    /**
     * Refuses to fetch a catalog query without any admitted actor
     */
    public function testMissingActorCannotDispatch(): void
    {
        $bus = $this->createMock(QueryBus::class);
        $bus->expects(self::never())->method('fetch');
        $this->expectException(AuthenticationRequired::class);

        new CatalogReads($bus)->read(null, new ListRoles(Pagination::strict()));
    }

    /**
     * Checks the required grants against the admitted actor before dispatch
     *
     * @param list<string> $grants
     */
    #[DataProvider('deniedQueries')]
    public function testWrongGrantsCannotDispatch(
        Query $query,
        array $grants
    ): void {
        $bus = $this->createMock(QueryBus::class);
        $bus->expects(self::never())->method('fetch');
        $this->expectException(PermissionDenied::class);

        new CatalogReads($bus)->read(self::actor($grants), $query);
    }

    /**
     * Supplies catalog queries with unrelated grants or only half of membership admission
     *
     * @return iterable<string, array{Query, list<string>}>
     */
    public static function deniedQueries(): iterable
    {
        $roleId = RoleId::fromString('07e382af-6057-4fb5-9016-fbddff21fc40');

        yield 'roles list' => [new ListRoles(Pagination::strict()), ['READ_PERMISSIONS']];
        yield 'roles detail' => [new GetRoleById($roleId), ['READ_PERMISSIONS']];
        yield 'permissions list' => [new ListPermissions(Pagination::strict()), ['READ_ROLES']];
        yield 'permissions detail' => [new GetPermissionById(PermissionId::fromString($roleId->toString())), ['READ_ROLES']];
        yield 'membership without roles' => [new GetRoleMembership($roleId), ['READ_PERMISSIONS']];
        yield 'membership without permissions' => [new GetRoleMembership($roleId), ['READ_ROLES']];
        yield 'users list' => [new ListUsers(Pagination::strict()), ['READ_ROLES']];
        yield 'user detail' => [new GetUserById(UserId::fromString($roleId->toString())), ['READ_ROLES']];
    }

    /**
     * Supplies a synthetic actor snapshot without contacting persistence
     *
     * @param list<string> $grants
     */
    private static function actor(array $grants): AccountPrincipal
    {
        $id = '07e382af-6057-4fb5-9016-fbddff21fc41';

        return new AccountPrincipal(UserId::fromString($id), RefreshSessionId::fromString($id), [
            'user_id' => $id, 'email' => 'reader@example.test', 'roles' => ['ROLE_SUPER_ADMIN'], 'permissions' => $grants
        ]);
    }
}
