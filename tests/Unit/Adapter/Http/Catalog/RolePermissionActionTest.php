<?php

declare(strict_types=1);

namespace Tests\Unit\Adapter\Http\Catalog;

use App\Adapter\Http\Account\AccountInput;
use App\Adapter\Http\Account\AccountResponder;
use App\Adapter\Http\Catalog\GrantRolePermissionAction;
use App\Adapter\Http\Catalog\RevokeRolePermissionAction;
use App\Adapter\Persistence\Account\CurrentRoleWriteAuthority;
use App\Application\Account\AccountPrincipal;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Fight\AccessControl\Domain\AccessControl\Permission\PermissionId;
use Fight\AccessControl\Domain\AccessControl\RefreshSession\RefreshSessionId;
use Fight\AccessControl\Domain\AccessControl\Role\Command\GrantPermissionToCustomRole;
use Fight\AccessControl\Domain\AccessControl\Role\Command\RevokePermissionFromCustomRole;
use Fight\AccessControl\Domain\AccessControl\Role\Role;
use Fight\AccessControl\Domain\AccessControl\Role\RoleId;
use Fight\AccessControl\Domain\AccessControl\Role\RoleName;
use Fight\AccessControl\Domain\AccessControl\Role\RoleRepository;
use Fight\AccessControl\Domain\AccessControl\Role\RoleRevision;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\Common\Adapter\Http\Psr17\JSendResponseFactory;
use Fight\Common\Application\Error\Exception\PermissionDenied;
use Fight\Common\Application\Error\Exception\ResourceNotFound;
use Fight\Common\Application\Error\Exception\StateConflict;
use Fight\Common\Application\Messaging\Command\CommandBus;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Slim\Factory\AppFactory;
use Slim\Psr7\Factory\ResponseFactory;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Psr7\Factory\StreamFactory;

/**
 * Class RolePermissionActionTest
 */
final class RolePermissionActionTest extends TestCase
{
    /**
     * Projects the committed predecessor outcome with no reread or result on denied intent
     */
    #[DataProvider('membershipIntents')]
    public function testReturnsTheExactMembershipOutcome(string $method, string $state): void
    {
        $roleId = RoleId::generate();
        $permissionId = PermissionId::generate();
        $actor = UserId::generate();
        $revision = RoleRevision::initial();
        $now = new DateTimeImmutable('2030-01-01T00:00:00Z');
        $present = $method === 'DELETE' && $state === 'changed';
        $role = Role::reconstitute(
            $roleId,
            RoleName::fromString('ROLE_OWNER'),
            $present ? [$permissionId] : [],
            false,
            $now,
            $now,
            $state === 'stale' ? $revision->next() : $revision
        );
        $principal = new AccountPrincipal($actor, RefreshSessionId::generate(), [
            'user_id' => $actor->toString(), 'email' => 'actor@example.test', 'roles' => [], 'permissions' => []
        ]);
        $repository = $this->createMock(RoleRepository::class);
        $repository->expects(in_array($state, ['unbound', 'withdrawn'], true) ? self::never() : self::once())
            ->method('getById')->with($roleId)->willReturn($state === 'absent' ? null : $role);
        $connection = $this->createMock(Connection::class);
        $connection->method('isTransactionActive')->willReturn(true);
        $connection->expects($state === 'unbound' ? self::never() : self::once())->method('fetchOne')
            ->with(self::stringContains('FOR SHARE'), [$actor->toString(), 'MANAGE_ROLE_PERMISSIONS'])
            ->willReturn($state === 'withdrawn' ? false : 1);
        $command = match ($method) {
            'PUT' => new GrantPermissionToCustomRole($actor, $roleId, $permissionId, $revision),
            'DELETE' => new RevokePermissionFromCustomRole($actor, $roleId, $permissionId, $revision)
        };
        $bus = $this->createMock(CommandBus::class);
        $writes = new CurrentRoleWriteAuthority(
            static fn (): AccountPrincipal => $principal,
            $connection,
            $bus,
            $repository
        );
        $execute = $bus->expects(self::once())->method('execute')->with($command);
        if ($state !== 'unbound') {
            $execute->willReturnCallback($writes->admit(...));
        }
        $error = match ($state) {
            'unbound' => LogicException::class,
            'withdrawn' => PermissionDenied::class,
            'absent' => ResourceNotFound::class,
            'stale' => StateConflict::class,
            default => null
        };
        if ($error !== null) {
            $this->expectException($error);
        }

        $responder = new AccountResponder(new JSendResponseFactory(new ResponseFactory(), new StreamFactory()));
        $action = match ($method) {
            'PUT' => new GrantRolePermissionAction($writes, $responder),
            'DELETE' => new RevokeRolePermissionAction($writes, $responder)
        };
        $path = '/roles/'.$roleId->toString().'/permissions/'.$permissionId->toString();
        $app = AppFactory::create(new ResponseFactory());
        $app->map([$method], '/roles/{roleId}/permissions/{permissionId}', $action->handle(...));
        $request = new ServerRequestFactory()->createServerRequest($method, $path)
            ->withHeader('Authorization', 'Bearer synthetic.access.credential')
            ->withAttribute(AccountInput::class, ['expected_revision' => $revision->toString(), 'confirm' => true])
            ->withAttribute(AccountPrincipal::class, $principal);
        $response = $app->handle($request);

        $result = $state === 'changed' ? $revision->next() : $revision;
        self::assertSame(200, $response->getStatusCode());
        self::assertSame(['status' => 'success', 'data' => ['revision' => $result->toString()]], json_decode(
            (string) $response->getBody(),
            true,
            flags: JSON_THROW_ON_ERROR
        ));
    }

    /**
     * Lists changes, confirmed no-ops and refusals
     *
     * @return iterable<array{string, string}>
     */
    public static function membershipIntents(): iterable
    {
        yield ['PUT', 'changed'];
        yield ['DELETE', 'changed'];
        yield ['DELETE', 'no-op'];
        yield ['PUT', 'stale'];
        yield ['PUT', 'absent'];
        yield ['PUT', 'withdrawn'];
        yield ['DELETE', 'unbound'];
    }
}
