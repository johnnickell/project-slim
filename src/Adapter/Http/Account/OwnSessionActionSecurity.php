<?php

declare(strict_types=1);

namespace App\Adapter\Http\Account;

use App\Adapter\Persistence\Account\AccountPrincipal;
use App\Adapter\Persistence\Account\CurrentAccountPrincipal;
use Fight\Common\Application\Error\Exception\AuthenticationRequired;
use Fight\Common\Application\Error\Exception\PermissionDenied;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Slim\Routing\RouteContext;

/**
 * Class OwnSessionActionSecurity
 *
 * Guards the matched own-session Action before input validation or dispatch
 */
final readonly class OwnSessionActionSecurity implements MiddlewareInterface
{
    /**
     * Constructs OwnSessionActionSecurity
     */
    public function __construct(private CurrentAccountPrincipal $principals)
    {
    }

    /**
     * Returns the admitted request principal, never a credential or caller-provided identity
     */
    public static function principal(ServerRequestInterface $request): AccountPrincipal
    {
        $principal = $request->getAttribute(AccountPrincipal::class);
        if (!$principal instanceof AccountPrincipal) {
            throw new AuthenticationRequired();
        }

        return $principal;
    }

    /**
     * @inheritDoc
     */
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $permissions = ActionAccess::inspect(RouteContext::fromRequest($request)->getRoute()?->getCallable());
        $principal = $this->principals->resolve(AccountInput::bearer($request));
        foreach ($permissions as $permission) {
            if (!in_array($permission, $principal->view['permissions'], true)) {
                throw new PermissionDenied();
            }
        }

        return $handler->handle($request->withAttribute(AccountPrincipal::class, $principal));
    }
}
