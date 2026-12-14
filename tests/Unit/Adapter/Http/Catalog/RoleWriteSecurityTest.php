<?php

declare(strict_types=1);

namespace Tests\Unit\Adapter\Http\Catalog;

use App\Adapter\Http\Api\V1\Role\CreateCustomRoleAction;
use App\Adapter\Http\Catalog\RoleWriteSecurity;
use App\Adapter\Persistence\Account\PostgresRoleWriteTransaction;
use App\Application\Account\AccountPrincipal;
use Doctrine\DBAL\Connection;
use Fight\AccessControl\Domain\AccessControl\RefreshSession\RefreshSessionId;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\Common\Application\Error\Exception\AuthenticationRequired;
use Fight\Common\Application\Error\Exception\PermissionDenied;
use Fight\Common\Application\Error\Exception\PreconditionFailed;
use Fight\Common\Application\Error\Exception\StateConflict;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Slim\Factory\AppFactory;
use Slim\Psr7\Factory\ResponseFactory;
use Slim\Psr7\Factory\ServerRequestFactory;

/**
 * Class RoleWriteSecurityTest
 */
final class RoleWriteSecurityTest extends TestCase
{
    /**
     * Checks the matched grant against the live actor and propagates only admitted requests
     */
    #[DataProvider('outcomes')]
    public function testAdmitsOnlyTheMatchedGrant(string $outcome): void
    {
        $actor = UserId::generate();
        $principal = new AccountPrincipal($actor, RefreshSessionId::generate(), [
            'user_id' => $actor->toString(), 'email' => 'actor@example.test', 'roles' => [], 'permissions' => []
        ]);
        $connection = $this->createMock(Connection::class);
        $connection->expects(self::once())->method('fetchOne')->with(
            'SELECT 1 FROM account_role_write_grant WHERE user_id = ? AND permission = ? FOR SHARE',
            [$actor->toString(), 'CREATE_ROLES']
        )->willReturn($outcome === 'denied' ? false : 1);
        $transaction = new PostgresRoleWriteTransaction($connection);
        $security = new RoleWriteSecurity(static function (string $bearer) use ($principal): AccountPrincipal {
            self::assertSame('synthetic.access.credential', $bearer);

            return $principal;
        }, $transaction, $connection);
        $handler = $this->createMock(RequestHandlerInterface::class);
        $response = new ResponseFactory()->createResponse(201);
        if ($outcome === 'denied') {
            $handler->expects(self::never())->method('handle');
            $this->expectException(PermissionDenied::class);
        } else {
            $handle = $handler->expects(self::once())->method('handle')->with(self::callback(
                static fn (ServerRequestInterface $request): bool =>
                    $request->getAttribute(AccountPrincipal::class) === $principal
            ));
            if ($outcome === 'conflict') {
                $handle->willThrowException(new PreconditionFailed());
                $this->expectException(StateConflict::class);
            } else {
                $handle->willReturn($response);
            }
        }

        self::assertSame($response, $security->process(self::request(CreateCustomRoleAction::class), $handler));
    }

    /**
     * Provides denial, conflict and admitted responses
     *
     * @return iterable<array{string}>
     */
    public static function outcomes(): iterable
    {
        yield ['denied'];
        yield ['conflict'];
        yield ['allowed'];
    }

    /**
     * Refuses an unauthenticated bearer before waiting for the account writer fence
     */
    public function testRejectsUnauthenticatedBearerBeforeWriterFence(): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->expects(self::never())->method('beginTransaction');
        $connection->expects(self::never())->method('fetchOne');
        $security = new RoleWriteSecurity(static function (): never {
            throw new AuthenticationRequired();
        }, new PostgresRoleWriteTransaction($connection), $connection);
        $handler = $this->createMock(RequestHandlerInterface::class);
        $handler->expects(self::never())->method('handle');
        $this->expectException(AuthenticationRequired::class);

        $security->process(self::request(CreateCustomRoleAction::class), $handler);
    }

    /**
     * Refuses a session lost while waiting even if it was live before the writer fence
     */
    public function testRejectsSessionLostWhileWaitingForWriterFence(): void
    {
        $actor = UserId::generate();
        $principal = new AccountPrincipal($actor, RefreshSessionId::generate(), [
            'user_id' => $actor->toString(), 'email' => 'actor@example.test', 'roles' => [], 'permissions' => []
        ]);
        $fenced = false;
        $connection = $this->createMock(Connection::class);
        $connection->method('executeStatement')->willReturnCallback(static function (string $sql) use (&$fenced): int {
            if ($sql === 'LOCK TABLE account_write_fence IN EXCLUSIVE MODE') {
                $fenced = true;
            }

            return 0;
        });
        $connection->method('isTransactionActive')->willReturnOnConsecutiveCalls(false, true);
        $connection->expects(self::once())->method('fetchOne')->willReturn(1);
        $connection->expects(self::once())->method('rollBack');
        $transaction = new PostgresRoleWriteTransaction($connection);
        $security = new RoleWriteSecurity(static function () use ($principal, &$fenced): AccountPrincipal {
            if ($fenced) {
                throw new AuthenticationRequired();
            }

            return $principal;
        }, $transaction, $connection);
        $handler = $this->createMock(RequestHandlerInterface::class);
        $handler->expects(self::once())->method('handle')->willReturnCallback(
            static function () use ($transaction): never {
                $transaction->fence();
                self::fail('A write could proceed after the session was lost.');
            }
        );
        $this->expectException(AuthenticationRequired::class);

        $security->process(self::request(CreateCustomRoleAction::class), $handler);
    }

    /**
     * Rejects an ambiguous Role grant before reaching authenticated code
     */
    public function testRejectsAmbiguousMatchedPermission(): void
    {
        $connection = $this->createStub(Connection::class);
        $security = new RoleWriteSecurity(self::fail(...), new PostgresRoleWriteTransaction($connection), $connection);
        $handler = $this->createMock(RequestHandlerInterface::class);
        $handler->expects(self::never())->method('handle');
        $this->expectException(LogicException::class);

        $security->process(self::request(MultipleRoleGrantsAction::class), $handler);
    }

    /**
     * Creates a synthetic request with Slim's matched callable metadata only
     */
    private static function request(string $action): ServerRequestInterface
    {
        $app = AppFactory::create(new ResponseFactory());
        $app->post('/roles', $action.':handle');
        $request = new ServerRequestFactory()->createServerRequest('POST', '/roles')
            ->withHeader('Authorization', 'Bearer synthetic.access.credential');

        return $app->addRoutingMiddleware()->performRouting($request);
    }
}
