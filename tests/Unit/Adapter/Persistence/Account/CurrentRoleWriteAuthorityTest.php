<?php

declare(strict_types=1);

namespace Tests\Unit\Adapter\Persistence\Account;

use App\Adapter\Persistence\Account\CurrentRoleWriteAuthority;
use App\Application\Account\AccountPrincipal;
use Doctrine\DBAL\Connection;
use Fight\AccessControl\Domain\AccessControl\RefreshSession\RefreshSessionId;
use Fight\AccessControl\Domain\AccessControl\Role\Command\CreateCustomRole;
use Fight\AccessControl\Domain\AccessControl\Role\Command\RemoveCustomRole;
use Fight\AccessControl\Domain\AccessControl\Role\Command\RenameCustomRole;
use Fight\AccessControl\Domain\AccessControl\Role\RoleId;
use Fight\AccessControl\Domain\AccessControl\Role\RoleName;
use Fight\AccessControl\Domain\AccessControl\Role\RoleRepository;
use Fight\AccessControl\Domain\AccessControl\Role\RoleRevision;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\Common\Application\Error\Exception\AuthenticationRequired;
use Fight\Common\Application\Error\Exception\PermissionDenied;
use Fight\Common\Application\Messaging\Command\CommandBus;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Class CurrentRoleWriteAuthorityTest
 */
final class CurrentRoleWriteAuthorityTest extends TestCase
{
    /**
     * Checks fresh actor and exact grant only when entering the write transaction
     */
    #[DataProvider('operations')]
    public function testChecksExactGrantUnderTheWriterFence(string $operation, string $grant): void
    {
        $actor = self::principal();
        $id = RoleId::generate();
        $name = RoleName::fromString('ROLE_EXAMPLE');
        $revision = RoleRevision::initial();
        $command = match ($operation) {
            'create' => new CreateCustomRole($actor->userId, $id, $name),
            'rename' => new RenameCustomRole($actor->userId, $id, $name, $revision),
            'remove' => new RemoveCustomRole($actor->userId, $id, $revision)
        };
        $database = $this->createMock(Connection::class);
        $database->method('isTransactionActive')->willReturn(true);
        $database->expects(self::once())->method('fetchOne')->with(
            'SELECT 1 FROM account_role_write_grant WHERE user_id = ? AND permission = ? FOR SHARE',
            [$actor->userId->toString(), $grant]
        )->willReturn(1);
        $bus = $this->createMock(CommandBus::class);
        $authority = $this->authority($actor, $database, $bus);
        $bus->expects(self::once())->method('execute')->with($command)->willReturnCallback($authority->admit(...));

        $authority->dispatch($command, 'synthetic-bearer');

        $this->expectException(AuthenticationRequired::class);
        $authority->admit();
    }

    /**
     * Provides each operation and its separately owned grant
     *
     * @return iterable<array{string, string}>
     */
    public static function operations(): iterable
    {
        yield ['create', 'CREATE_ROLES'];
        yield ['rename', 'UPDATE_ROLES'];
        yield ['remove', 'DELETE_ROLES'];
    }

    /**
     * Rejects a grant withdrawn since matched Action admission
     */
    public function testDoesNotRetainFailedAdmission(): void
    {
        $principal = self::principal();
        $database = $this->createStub(Connection::class);
        $database->method('isTransactionActive')->willReturn(true);
        $database->method('fetchOne')->willReturn(false);
        $bus = $this->createStub(CommandBus::class);
        $authority = $this->authority($principal, $database, $bus);
        $bus->method('execute')->willReturnCallback($authority->admit(...));
        $command = new CreateCustomRole($principal->userId, RoleId::generate(), RoleName::fromString('ROLE_EXAMPLE'));

        try {
            $authority->dispatch($command, 'synthetic-bearer');
            self::fail('A withdrawn grant cannot authorize a write.');
        } catch (PermissionDenied) {
            $this->expectException(AuthenticationRequired::class);
            $authority->admit();
        }
    }

    /**
     * Rejects a different actor before inspecting its grants
     */
    public function testDoesNotAdmitAnotherActor(): void
    {
        $principal = self::principal();
        $database = $this->createMock(Connection::class);
        $database->method('isTransactionActive')->willReturn(true);
        $database->expects(self::never())->method('fetchOne');
        $bus = $this->createStub(CommandBus::class);
        $authority = $this->authority($principal, $database, $bus);
        $bus->method('execute')->willReturnCallback($authority->admit(...));
        $command = new CreateCustomRole(UserId::generate(), RoleId::generate(), RoleName::fromString('ROLE_EXAMPLE'));

        $this->expectException(AuthenticationRequired::class);
        $authority->dispatch($command, 'synthetic-bearer');
    }

    /**
     * Rejects nested dispatch rather than reusing another command's scope
     */
    public function testDoesNotAdmitNestedDispatch(): void
    {
        $principal = self::principal();
        $database = $this->createStub(Connection::class);
        $bus = $this->createStub(CommandBus::class);
        $authority = $this->authority($principal, $database, $bus);
        $command = new CreateCustomRole($principal->userId, RoleId::generate(), RoleName::fromString('ROLE_EXAMPLE'));
        $bus->method('execute')->willReturnCallback(static function () use ($authority, $command): void {
            $authority->dispatch($command, 'nested-bearer');
        });

        $this->expectException(LogicException::class);
        $authority->dispatch($command, 'synthetic-bearer');
    }

    /**
     * Binds the synthetic principal and isolated dependencies
     */
    private function authority(
        AccountPrincipal $principal,
        Connection $database,
        CommandBus $bus
    ): CurrentRoleWriteAuthority {
        return new CurrentRoleWriteAuthority(
            static fn (): AccountPrincipal => $principal,
            $database,
            $bus,
            $this->createStub(RoleRepository::class)
        );
    }

    /**
     * Creates a synthetic principal with no implied authority from its Role name
     */
    private static function principal(): AccountPrincipal
    {
        $id = UserId::generate();

        return new AccountPrincipal($id, RefreshSessionId::generate(), [
            'user_id'     => $id->toString(),
            'email'       => 'synthetic@example.test',
            'roles'       => ['ROLE_SUPER_ADMIN'],
            'permissions' => []
        ]);
    }
}
