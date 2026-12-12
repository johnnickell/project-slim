<?php

declare(strict_types=1);

namespace Tests\Unit\Adapter\Http\Catalog;

use App\Adapter\Http\Account\AccountInput;
use App\Adapter\Http\Account\AccountResponder;
use App\Adapter\Http\Catalog\CatalogInput;
use App\Adapter\Http\Catalog\CatalogResponder;
use App\Adapter\Http\Catalog\CreateCustomRoleAction;
use App\Adapter\Http\Catalog\RemoveCustomRoleAction;
use App\Adapter\Http\Catalog\RenameCustomRoleAction;
use App\Adapter\Persistence\Account\CurrentRoleWriteAuthority;
use App\Application\Account\AccountPrincipal;
use Doctrine\DBAL\Connection;
use Fight\AccessControl\Domain\AccessControl\RefreshSession\RefreshSessionId;
use Fight\AccessControl\Domain\AccessControl\Role\Command\CreateCustomRole;
use Fight\AccessControl\Domain\AccessControl\Role\Command\RemoveCustomRole;
use Fight\AccessControl\Domain\AccessControl\Role\Command\RenameCustomRole;
use Fight\AccessControl\Domain\AccessControl\Role\Query\GetRoleById;
use Fight\AccessControl\Domain\AccessControl\Role\Query\RoleView;
use Fight\AccessControl\Domain\AccessControl\Role\RoleId;
use Fight\AccessControl\Domain\AccessControl\Role\RoleName;
use Fight\AccessControl\Domain\AccessControl\Role\RoleRepository;
use Fight\AccessControl\Domain\AccessControl\Role\RoleRevision;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\Common\Adapter\Http\Error\SafeHttpFailure;
use Fight\Common\Adapter\Http\Psr17\JSendResponseFactory;
use Fight\Common\Application\Error\Exception\PreconditionFailed;
use Fight\Common\Application\Error\Exception\RuleViolation;
use Fight\Common\Application\Error\Exception\StateConflict;
use Fight\Common\Application\Messaging\Command\CommandBus;
use Fight\Common\Application\Messaging\Query\QueryBus;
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

        $response = new CreateCustomRoleAction($this->writes($bus), self::response())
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
    public function testUsesDisplayedRoleIntent(string $method, bool $conflict): void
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
            $this->expectException(StateConflict::class);
        }

        $queryBus = $this->createMock(QueryBus::class);
        if ($rename && !$conflict) {
            $queryBus->expects(self::once())->method('fetch')->with(new GetRoleById($role))
                ->willReturn(new RoleView($role, $name, false, [], $revision->next()));
        } else {
            $queryBus->expects(self::never())->method('fetch');
        }

        $writes = $this->writes($commandBus);
        $responder = self::response();
        $action = new RemoveCustomRoleAction($writes, $responder);
        if ($rename) {
            $action = new RenameCustomRoleAction($writes, $queryBus, new CatalogResponder($responder));
        }
        $app = AppFactory::create(new ResponseFactory());
        $app->map([$method], '/roles/{roleId}', $action->handle(...));
        $input = ['expected_revision' => self::REVISION] + ($rename ? ['name' => 'ROLE_RENAMED'] : ['confirm' => true]);

        $response = $app->handle(self::request($method, $input));

        $expected = $rename ? [
            'role_id'  => self::ROLE,
            'name'     => 'ROLE_RENAMED',
            'managed'  => false,
            'revision' => $revision->next()->toString()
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
     * @return iterable<array{string, bool}>
     */
    public static function changes(): iterable
    {
        yield ['PATCH', false];
        yield ['PATCH', true];
        yield ['DELETE', false];
        yield ['DELETE', true];
    }

    /**
     * Maps a reserved Role name refusal without exposing package diagnostics
     */
    public function testCreateMapsRuleRefusal(): void
    {
        $bus = $this->createStub(CommandBus::class);
        $bus->method('execute')->willThrowException(new RuleViolation());

        $this->expectException(StateConflict::class);
        new CreateCustomRoleAction($this->writes($bus), self::response())
            ->handle(self::request('POST', ['name' => 'ROLE_SUPER_ADMIN']));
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

    /**
     * Supplies the Action-level command boundary without opening PostgreSQL
     */
    private function writes(CommandBus $bus): CurrentRoleWriteAuthority
    {
        return new CurrentRoleWriteAuthority(
            self::principal(...),
            $this->createStub(Connection::class),
            $bus,
            $this->createStub(RoleRepository::class)
        );
    }
}
