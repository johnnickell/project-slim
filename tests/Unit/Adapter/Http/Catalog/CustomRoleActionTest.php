<?php

declare(strict_types=1);

namespace Tests\Unit\Adapter\Http\Catalog;

use App\Adapter\Http\Account\AccountInput;
use App\Adapter\Http\Api\V1\Role\CreateCustomRoleAction;
use App\Adapter\Http\Api\V1\Role\RemoveCustomRoleAction;
use App\Adapter\Http\Api\V1\Role\RenameCustomRoleAction;
use App\Adapter\Http\Catalog\CatalogInput;
use App\Adapter\Http\Responder\Api\V1\AccountResponder;
use App\Adapter\Http\Responder\Api\V1\CatalogResponder;
use App\Adapter\Http\Responder\Api\V1\Role\RoleWriteResponder;
use App\Application\Account\AccountPrincipal;
use DateTimeImmutable;
use Fight\AccessControl\Domain\AccessControl\RefreshSession\RefreshSessionId;
use Fight\AccessControl\Domain\AccessControl\Role\Command\CreateCustomRole;
use Fight\AccessControl\Domain\AccessControl\Role\Command\RemoveCustomRole;
use Fight\AccessControl\Domain\AccessControl\Role\Command\RenameCustomRole;
use Fight\AccessControl\Domain\AccessControl\Role\Role;
use Fight\AccessControl\Domain\AccessControl\Role\RoleId;
use Fight\AccessControl\Domain\AccessControl\Role\RoleName;
use Fight\AccessControl\Domain\AccessControl\Role\RoleRepository;
use Fight\AccessControl\Domain\AccessControl\Role\RoleRevision;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\Common\Adapter\Http\Error\SafeHttpFailure;
use Fight\Common\Adapter\Http\Psr17\JSendResponseFactory;
use Fight\Common\Application\Error\Exception\PreconditionFailed;
use Fight\Common\Application\Messaging\Command\CommandBus;
use Fight\Common\Domain\Messaging\Command\Command;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ServerRequestInterface;
use Slim\Factory\AppFactory;
use Slim\Psr7\Factory\ResponseFactory;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Psr7\Factory\StreamFactory;

/**
 * Class CustomRoleActionTest
 */
final class CustomRoleActionTest extends TestCase
{
    private const string ROLE = '09e382af-6057-4fb5-9016-fbddff21fc41';
    private const string REVISION = '09e382af-6057-4fb5-9016-fbddff21fc42:1';
    private const string ACTOR = '09e382af-6057-4fb5-9016-fbddff21fc43';

    /**
     * Returns the exact generated ID sent to the package command bus
     */
    public function testCreateReturnsTheCommittedCommandId(): void
    {
        $role = null;
        $bus = $this->createMock(CommandBus::class);
        $created = static function (Command $command) use (&$role): void {
            self::assertInstanceOf(CreateCustomRole::class, $command);
            self::assertSame('ROLE_NEW', $command->getName()->toString());
            self::assertSame(self::ACTOR, $command->getActorId()->toString());
            $role = $command->getRoleId()->toString();
        };
        $bus->expects(self::once())->method('execute')->willReturnCallback($created);

        $response = new CreateCustomRoleAction($bus, new RoleWriteResponder(self::response()), static fn () => null)
            ->handle(self::request('POST', ['name' => 'ROLE_NEW']));

        self::assertSame(201, $response->getStatusCode());
        self::assertSame(['status' => 'success', 'data' => ['role_id' => $role]], json_decode(
            (string) $response->getBody(),
            true,
            flags: JSON_THROW_ON_ERROR
        ));
    }

    /**
     * Maps the admitted actor, route ID and displayed revision, never a caller-selected actor
     */
    #[DataProvider('changes')]
    public function testUsesDisplayedRoleIntent(string $method, bool $noOp, bool $conflict): void
    {
        $role = RoleId::fromString(self::ROLE);
        $actor = UserId::fromString(self::ACTOR);
        $name = RoleName::fromString('ROLE_RENAMED');
        $revision = RoleRevision::fromString(self::REVISION);
        $rename = $method === 'PATCH';
        $command = new RemoveCustomRole($actor, $role, $revision);
        if ($rename) {
            $command = new RenameCustomRole($actor, $role, $name, $revision);
        }
        $commandBus = $this->createMock(CommandBus::class);
        $call = $commandBus->expects(self::once())->method('execute')->with($command);
        if ($conflict) {
            $call->willThrowException(new PreconditionFailed());
            $this->expectException(PreconditionFailed::class);
        }

        $responder = self::response();
        $action = new RemoveCustomRoleAction($commandBus, new RoleWriteResponder($responder), static fn () => null);
        if ($rename) {
            $roleRepository = $this->createMock(RoleRepository::class);
            $now = new DateTimeImmutable('2030-01-01T00:00:00Z');
            $predecessor = $noOp ? $name : RoleName::fromString('ROLE_OLD');
            $roleRepository->expects(self::once())->method('getById')->with($role)
                ->willReturn(Role::reconstitute($role, $predecessor, [], false, $now, $now, $revision));
            $action = new RenameCustomRoleAction(
                $commandBus,
                $roleRepository,
                new CatalogResponder($responder),
                static fn () => null
            );
        }
        $app = AppFactory::create(new ResponseFactory());
        $app->map([$method], '/roles/{roleId}', $action->handle(...));
        $input = ['expected_revision' => self::REVISION] + ($rename ? ['name' => 'ROLE_RENAMED'] : ['confirm' => true]);

        $response = $app->handle(self::request($method, $input));

        $expected = $rename ? [
            'role_id'  => self::ROLE,
            'name'     => 'ROLE_RENAMED',
            'managed'  => false,
            'revision' => ($noOp ? $revision : $revision->next())->toString()
        ] : null;
        self::assertSame(200, $response->getStatusCode());
        self::assertSame(['status' => 'success', 'data' => $expected], json_decode(
            (string) $response->getBody(),
            true,
            flags: JSON_THROW_ON_ERROR
        ));
    }

    /**
     * Provides revision-aware mutations with and without conflicts
     *
     * @return iterable<array{string, bool, bool}>
     */
    public static function changes(): iterable
    {
        yield ['PATCH', false, false];
        yield ['PATCH', true, false];
        yield ['PATCH', false, true];
        yield ['DELETE', false, false];
        yield ['DELETE', false, true];
    }

    /**
     * Rejects malformed revisions rather than sending an unqualified command
     */
    public function testRejectsMalformedRevision(): void
    {
        $this->expectException(SafeHttpFailure::class);
        CatalogInput::roleRevision('09e382af-6057-4fb5-9016-fbddff21fc42:0');
    }

    /**
     * Rejects invalid Role name syntax at the safe input boundary
     */
    public function testRejectsInvalidRoleName(): void
    {
        $this->expectException(SafeHttpFailure::class);
        CatalogInput::roleName('ROLE_UNSUPPORTED1');
    }

    /**
     * Builds an Action request with already validated input and admitted identity
     *
     * @phpstan-param array<string, mixed> $input
     */
    private static function request(string $method, array $input): ServerRequestInterface
    {
        return new ServerRequestFactory()->createServerRequest($method, '/roles/'.self::ROLE)
            ->withHeader('Authorization', 'Bearer synthetic.access.credential')
            ->withAttribute(AccountInput::class, $input)
            ->withAttribute(AccountPrincipal::class, self::principal());
    }

    /**
     * Creates the admitted synthetic actor
     */
    private static function principal(): AccountPrincipal
    {
        return new AccountPrincipal(UserId::fromString(self::ACTOR), RefreshSessionId::generate(), [
            'user_id' => self::ACTOR, 'email' => 'actor@example.test', 'roles' => [], 'permissions' => []
        ]);
    }

    /**
     * Builds the common safe response encoder
     */
    private static function response(): AccountResponder
    {
        return new AccountResponder(new JSendResponseFactory(new ResponseFactory(), new StreamFactory()));
    }
}
