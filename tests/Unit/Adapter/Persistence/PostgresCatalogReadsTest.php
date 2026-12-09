<?php

declare(strict_types=1);

namespace Tests\Unit\Adapter\Persistence;

use App\Adapter\Persistence\Account\PostgresCatalogReads;
use App\Application\Account\GetRoleMembership;
use App\Application\Account\RoleMembership;
use Doctrine\DBAL\Connection;
use Fight\AccessControl\Domain\AccessControl\Permission\PermissionId;
use Fight\AccessControl\Domain\AccessControl\Permission\Query\GetPermissionById;
use Fight\AccessControl\Domain\AccessControl\Permission\Query\ListPermissions;
use Fight\AccessControl\Domain\AccessControl\Permission\Query\PermissionView;
use Fight\AccessControl\Domain\AccessControl\RefreshSession\Query\ListActiveSessions;
use Fight\AccessControl\Domain\AccessControl\RefreshSession\RefreshSessionId;
use Fight\AccessControl\Domain\AccessControl\Role\Query\GetRoleById;
use Fight\AccessControl\Domain\AccessControl\Role\Query\ListRoles;
use Fight\AccessControl\Domain\AccessControl\Role\Query\RoleView;
use Fight\AccessControl\Domain\AccessControl\Role\RoleId;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\Common\Application\Error\Exception\ResourceNotFound;
use Fight\Common\Domain\Messaging\Query\Query;
use Fight\Common\Domain\Messaging\Query\QueryMessage;
use Fight\Common\Domain\Repository\Pagination;
use Fight\Common\Domain\Repository\ResultSet;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Class PostgresCatalogReadsTest
 */
final class PostgresCatalogReadsTest extends TestCase
{
    private const string ROLE = '07e382af-6057-4fb5-9016-fbddff21fc40';
    private const string PERMISSION = '07e382af-6057-4fb5-9016-fbddff21fc41';
    private const string REVISION = '07e382af-6057-4fb5-9016-fbddff21fc42:2';
    private const array ROLE_ROW = ['id' => self::ROLE, 'name' => 'ROLE_READER', 'managed' => 1, 'revision' => self::REVISION];
    private const array PERMISSION_ROW = ['id' => self::PERMISSION, 'name' => 'READ_ROLES', 'managed' => 0, 'tier' => 'ADMIN_SAFE'];

    /**
     * Declares the owned membership query as the handler's registration class
     */
    public function test_that_query_registration_returns_expected_class(): void
    {
        self::assertSame(GetRoleMembership::class, PostgresCatalogReads::queryRegistration());
    }

    /**
     * Preserves database totals and drops a count-only row instead of projecting a phantom record
     *
     * @param list<array<string, mixed>> $rows
     * @param list<string>               $ids
     */
    #[DataProvider('pages')]
    public function testProjectsPage(Query $query, array $rows, array $ids, int $page, int $total): void
    {
        $connection = $this->createStub(Connection::class);
        $connection->method('fetchAllAssociative')->willReturn($rows);
        $view = new PostgresCatalogReads($connection)->handle(QueryMessage::create($query));

        self::assertInstanceOf(ResultSet::class, $view);
        $actual = [];
        foreach ($view as $record) {
            $actual[] = $record instanceof RoleView ? $record->getRoleId()->toString() : $record->getPermissionId()->toString();
        }

        self::assertSame([$page, 1, $total, $ids], [$view->page(), $view->perPage(), $view->totalRecords(), $actual]);
    }

    /**
     * Supplies both catalog row types and the PostgreSQL count-only shape
     *
     * @return iterable<string, array{Query, list<array<string, mixed>>, list<string>, int, int}>
     */
    public static function pages(): iterable
    {
        yield 'role row with implicit name order' => [new ListRoles(Pagination::strict(1, 1)), [self::ROLE_ROW + ['total' => 1]], [self::ROLE], 1, 1];
        yield 'permission row with created order' => [new ListPermissions(Pagination::strict(1, 1, ['Created' => 'ASC'])), [self::PERMISSION_ROW + ['total' => 3]], [self::PERMISSION], 1, 3];
        yield 'past the end with ID order' => [new ListRoles(Pagination::strict(5, 1, ['ID' => 'DESC'])), [['id' => null, 'total' => 4]], [], 5, 4];
    }

    /**
     * Projects the exact role identity and does not infer any membership from its row
     */
    public function testRoleIdentityDoesNotIncludeMembership(): void
    {
        $connection = $this->createStub(Connection::class);
        $connection->method('fetchAssociative')->willReturn(self::ROLE_ROW);
        $view = new PostgresCatalogReads($connection)->handle(QueryMessage::create(new GetRoleById(RoleId::fromString(self::ROLE))));

        self::assertInstanceOf(RoleView::class, $view);
        self::assertSame([self::ROLE, 'ROLE_READER', true, self::REVISION, []], [
            $view->getRoleId()->toString(), $view->getName()->toString(), $view->isManaged(),
            $view->getRevision()->toString(), $view->getPermissionIds()
        ]);
    }

    /**
     * Projects a Permission definition without interpreting membership or actor authority
     */
    public function testProjectsPermissionDefinition(): void
    {
        $connection = $this->createStub(Connection::class);
        $connection->method('fetchAssociative')->willReturn(self::PERMISSION_ROW);
        $query = new GetPermissionById(PermissionId::fromString(self::PERMISSION));
        $view = new PostgresCatalogReads($connection)->handle(QueryMessage::create($query));

        self::assertInstanceOf(PermissionView::class, $view);
        self::assertSame([self::PERMISSION, 'READ_ROLES', 'ADMIN_SAFE', false], [
            $view->getPermissionId()->toString(), $view->getName()->toString(), $view->getTier()->value, $view->isManaged()
        ]);
    }

    /**
     * Distinguishes absent detail or membership targets from available empty results
     */
    #[DataProvider('missingTargets')]
    public function testMissingTargetIsNotFound(Query $query, string $fetch, mixed $rows): void
    {
        $connection = $this->createStub(Connection::class);
        $connection->method($fetch)->willReturn($rows);
        $this->expectException(ResourceNotFound::class);

        new PostgresCatalogReads($connection)->handle(QueryMessage::create($query));
    }

    /**
     * Supplies the two distinct PostgreSQL absence shapes
     *
     * @return iterable<string, array{Query, string, false|array{}}>
     */
    public static function missingTargets(): iterable
    {
        $role = RoleId::fromString(self::ROLE);

        yield 'missing detail' => [new GetRoleById($role), 'fetchAssociative', false];
        yield 'missing membership target' => [new GetRoleMembership($role), 'fetchAllAssociative', []];
    }

    /**
     * Preserves the Role revision even when the left join finds no assigned Permission
     *
     * @param array<string, mixed> $row
     * @param list<string>         $ids
     */
    #[DataProvider('membershipRows')]
    public function testProjectsRoleMembership(array $row, array $ids): void
    {
        $connection = $this->createStub(Connection::class);
        $connection->method('fetchAllAssociative')->willReturn([$row + ['revision' => self::REVISION]]);
        $query = new GetRoleMembership(RoleId::fromString(self::ROLE));
        $view = new PostgresCatalogReads($connection)->handle(QueryMessage::create($query));

        self::assertInstanceOf(RoleMembership::class, $view);
        self::assertSame([self::ROLE, self::REVISION, $ids], [
            $view->roleId->toString(), $view->revision->toString(),
            array_map(static fn (PermissionView $permission): string => $permission->getPermissionId()->toString(), $view->permissions)
        ]);
    }

    /**
     * Supplies an assigned definition and an existing Role without membership
     *
     * @return iterable<string, array{array<string, mixed>, list<string>}>
     */
    public static function membershipRows(): iterable
    {
        yield 'one assigned definition' => [self::PERMISSION_ROW, [self::PERMISSION]];
        yield 'Role without assignments' => [['id' => null], []];
    }

    /**
     * Refuses unsupported in-process read inputs before they touch storage
     */
    #[DataProvider('unsupportedQueries')]
    public function testUnsupportedReadNeverHitsStorage(Query $query): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->expects(self::never())->method('fetchAllAssociative');
        $connection->expects(self::never())->method('fetchAssociative');
        $this->expectException(LogicException::class);

        new PostgresCatalogReads($connection)->handle(QueryMessage::create($query));
    }

    /**
     * Supplies an unsupported operation and a sort outside the catalog contract
     *
     * @return iterable<string, array{Query}>
     */
    public static function unsupportedQueries(): iterable
    {
        $user = UserId::fromString(self::ROLE);

        yield 'unregistered operation' => [new ListActiveSessions(
            $user,
            $user,
            RefreshSessionId::fromString(self::PERMISSION),
            Pagination::strict()
        )];
        yield 'unknown sort' => [new ListRoles(Pagination::strict(1, 1, ['Tier' => 'ASC']))];
    }
}
