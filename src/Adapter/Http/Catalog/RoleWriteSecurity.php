<?php

declare(strict_types=1);

namespace App\Adapter\Http\Catalog;

use App\Adapter\Http\Account\AccountInput;
use App\Adapter\Http\Account\ActionAccess;
use App\Adapter\Persistence\Account\PostgresRoleWriteTransaction;
use App\Application\Account\AccountPrincipal;
use Closure;
use Doctrine\DBAL\Connection;
use Fight\Common\Application\Error\Exception\PermissionDenied;
use Fight\Common\Application\Error\Exception\PreconditionFailed;
use Fight\Common\Application\Error\Exception\RuleViolation;
use Fight\Common\Application\Error\Exception\StateConflict;
use LogicException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Slim\Routing\RouteContext;

/**
 * Class RoleWriteSecurity
 */
final readonly class RoleWriteSecurity implements MiddlewareInterface
{
    /**
     * Constructs RoleWriteSecurity
     *
     * @phpstan-param Closure(string): AccountPrincipal $resolvePrincipal
     */
    public function __construct(
        private Closure $resolvePrincipal,
        private PostgresRoleWriteTransaction $roleWriteTransaction,
        private Connection $connection
    ) {
    }

    /**
     * @inheritDoc
     */
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $permissions = ActionAccess::inspect(RouteContext::fromRequest($request)->getRoute()?->getCallable());
        if (count($permissions) !== 1) {
            throw new LogicException('A Role write Action must declare exactly one grant.');
        }

        $bearer = AccountInput::bearer($request);
        // Refuse stale credentials before waiting, but only trust the principal resolved under the fence.
        ($this->resolvePrincipal)($bearer);
        try {
            return $this->roleWriteTransaction->withAdmission(
                function () use ($bearer, $permissions): AccountPrincipal {
                    $principal = ($this->resolvePrincipal)($bearer);
                    $grant = $this->connection->fetchOne(
                        'SELECT 1 FROM account_role_write_grant WHERE user_id = ? AND permission = ? FOR SHARE',
                        [$principal->userId->toString(), $permissions[0]]
                    );
                    if ($grant === false) {
                        throw new PermissionDenied();
                    }

                    return $principal;
                },
                static fn (AccountPrincipal $principal): ResponseInterface =>
                    $handler->handle($request->withAttribute(AccountPrincipal::class, $principal))
            );
        } catch (PreconditionFailed | RuleViolation) {
            throw new StateConflict();
        }
    }
}
