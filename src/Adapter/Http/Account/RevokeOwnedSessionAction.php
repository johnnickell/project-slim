<?php

declare(strict_types=1);

namespace App\Adapter\Http\Account;

use App\Adapter\Persistence\Account\CurrentAccountPrincipal;
use App\Adapter\Persistence\Account\SessionRevocationAdmission;
use Fight\AccessControl\Domain\AccessControl\RefreshSession\Command\RevokeSession;
use Fight\AccessControl\Domain\AccessControl\RefreshSession\RefreshSessionId;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\Common\Adapter\Http\Error\SafeHttpFailure;
use Fight\Common\Application\Error\Exception\PermissionDenied;
use Fight\Common\Application\Error\Exception\ResourceNotFound;
use Fight\Common\Application\Error\Exception\RuleViolation;
use Fight\Common\Application\Error\Exception\StateConflict;
use Fight\Common\Application\Messaging\Command\CommandBus;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Slim\Routing\RouteContext;

/**
 * Class RevokeOwnedSessionAction
 */
final readonly class RevokeOwnedSessionAction
{
    /**
     * Constructs RevokeOwnedSessionAction
     */
    public function __construct(
        private CurrentAccountPrincipal $principal,
        private SessionRevocationAdmission $admission,
        private CommandBus $commands,
        private AccountResponder $response
    ) {
    }

    /**
     * Revokes another owned session with live Bearer and DELETE_OWN_SESSIONS
     *
     * DELETE /api/v1/me/sessions/{sessionId} requires exact same Origin and an empty JSON object.
     * Returns no-store 200 with null data after commit,
     * or 409 without target details for unavailable targets. Current session returns 409 with use_logout.
     */
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $access = AccountInput::bearer($request);
        $value = RouteContext::fromRequest($request)->getRoute()?->getArgument('sessionId') ?? '';
        if (preg_match('/\A[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/', $value) !== 1) {
            throw SafeHttpFailure::badRequest();
        }

        $target = RefreshSessionId::fromString($value);
        $command = $this->principal->withAuthority($access, function (
            UserId $user,
            RefreshSessionId $current,
            array $principal
        ) use ($target): RevokeSession {
            $this->requirePermission($principal['permissions']);

            return new RevokeSession($user, $current, $target, null);
        });

        try {
            $this->admission->dispatch(
                fn () => $this->requirePermission($this->principal->read($access)['permissions']),
                fn () => $this->commands->execute($command)
            );
        } catch (ResourceNotFound | PermissionDenied) {
            throw new StateConflict();
        } catch (RuleViolation) {
            return $this->response->useLogout();
        }

        return $this->response->respond();
    }

    /**
     * Rejects missing current write permission instead of trusting token or role labels
     *
     * @phpstan-param list<string> $permissions
     */
    private function requirePermission(array $permissions): void
    {
        if (!in_array('DELETE_OWN_SESSIONS', $permissions, true)) {
            // Keep caller denial distinct from the package's cross-owner target refusal.
            throw SafeHttpFailure::fromNative(403);
        }
    }
}
