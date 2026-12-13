<?php

declare(strict_types=1);

namespace Tests\Unit\Adapter\Persistence\Account;

use App\Adapter\Persistence\Account\PostgresPermissionRepository;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Fight\AccessControl\Domain\AccessControl\Permission\Permission;
use Fight\AccessControl\Domain\AccessControl\Permission\PermissionId;
use Fight\AccessControl\Domain\AccessControl\Permission\PermissionName;
use Fight\AccessControl\Domain\AccessControl\Permission\PermissionTier;
use Fight\Common\Domain\Repository\Pagination;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Class PostgresPermissionRepositoryTest
 */
final class PostgresPermissionRepositoryTest extends TestCase
{
    private const string TIME = '2030-01-01T00:00:00.123456Z';

    /**
     * Distinguishes missing and corrupt rows from eligible custom and managed Permission definitions
     */
    #[DataProvider('definitionStates')]
    public function testReadsAuthoritativeDefinition(string $state, PermissionTier $tier, bool $managed): void
    {
        $id = PermissionId::generate();
        $database = $this->createMock(Connection::class);
        $record = [
            'name'       => 'READ_ROLES',
            'tier'       => $tier->value,
            'created_at' => self::TIME,
            'managed'    => $managed ? 1 : 0
        ];
        $database->expects(self::once())->method('fetchAssociative')
            ->with(self::stringContains('WHERE id = ? FOR SHARE'), [$id->toString()])
            ->willReturn($state === 'absent' ? false : $record);
        if ($state === 'invalid') {
            $this->expectException(LogicException::class);
        }

        $actual = new PostgresPermissionRepository($database)->getById($id);

        if ($state === 'absent') {
            self::assertNull($actual);

            return;
        }
        self::assertInstanceOf(Permission::class, $actual);
        self::assertSame($id, $actual->getId());
        self::assertSame('READ_ROLES', $actual->getName()->toString());
        self::assertSame($managed, $actual->isManaged());
        self::assertSame($tier, $actual->getTier());
        self::assertEquals(new DateTimeImmutable(self::TIME), $actual->getCreatedAt());
    }

    /**
     * Lists possible lookup and persisted definition states
     *
     * @return iterable<array{string, PermissionTier, bool}>
     */
    public static function definitionStates(): iterable
    {
        yield ['absent', PermissionTier::ADMIN_SAFE, false];
        yield ['present', PermissionTier::ADMIN_SAFE, false];
        yield ['present', PermissionTier::SUPER_ADMIN_ONLY, true];
        yield ['invalid', PermissionTier::SUPER_ADMIN_ONLY, false];
    }

    /**
     * Rejects definition operations outside the registered membership contract
     *
     * @phpstan-param list<mixed> $arguments
     */
    #[DataProvider('unsupportedOperations')]
    public function testRejectsUnregisteredOperations(string $method, array $arguments): void
    {
        $database = $this->createMock(Connection::class);
        $database->expects(self::never())->method('executeStatement');
        $permissionRepository = new PostgresPermissionRepository($database);

        $this->expectException(LogicException::class);
        $permissionRepository->$method(...$arguments);
    }

    /**
     * Lists the wider package port's unused operations
     *
     * @return iterable<array{string, list<mixed>}>
     */
    public static function unsupportedOperations(): iterable
    {
        $id = PermissionId::generate();
        $name = PermissionName::fromString('READ_ROLES');
        $definition = Permission::define($id, $name, new DateTimeImmutable(self::TIME));
        yield ['add', [$definition]];
        yield ['getByName', [$name]];
        yield ['getByIds', [[$id]]];
        yield ['getAll', [Pagination::strict()]];
        yield ['getManaged', []];
        yield ['hasFeatureReference', [$id]];
        yield ['replace', [$definition, $definition]];
        yield ['remove', [$definition]];
    }
}
