<?php

declare(strict_types=1);

namespace App\Adapter\Http\Api\V1\Me;

use App\Adapter\Http\Account\AccountActionSecurity;
use App\Adapter\Http\Attribute\RequiresPermission;
use App\Adapter\Http\Responder\Api\V1\Me\OwnedSessionsResponder;
use Fight\AccessControl\Domain\AccessControl\RefreshSession\Command\RevokeSession;
use Fight\AccessControl\Domain\AccessControl\RefreshSession\RefreshSessionId;
use Fight\Common\Adapter\Http\Error\SafeHttpFailure;
use Fight\Common\Application\Attribute\Validation;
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
#[RequiresPermission('DELETE_OWN_SESSIONS')]
final readonly class RevokeOwnedSessionAction
{
    /**
     * Constructs RevokeOwnedSessionAction
     */
    public function __construct(
        private CommandBus $commandBus,
        private OwnedSessionsResponder $ownedSessionsResponder
    ) {
    }

    /**
     * Revokes another owned session with live Bearer and DELETE_OWN_SESSIONS
     *
     * DELETE /api/v1/me/sessions/{sessionId} requires exact same Origin and an empty JSON object.
     * Returns no-store 200 with null data after commit,
     * or 409 without target details for unavailable targets. Current session returns 409 with use_logout.
     */
    #[Validation]
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $principal = AccountActionSecurity::principal($request);
        $targetArgument = RouteContext::fromRequest($request)->getRoute()?->getArgument('sessionId') ?? '';
        $canonicalUuid = '/\A[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/';
        if (preg_match($canonicalUuid, $targetArgument) !== 1) {
            throw SafeHttpFailure::badRequest();
        }

        $targetId = RefreshSessionId::fromString($targetArgument);

        try {
            $this->commandBus->execute(new RevokeSession(
                $principal->userId(),
                $principal->sessionId(),
                $targetId,
                null
            ));
        } catch (ResourceNotFound | PermissionDenied) {
            throw new StateConflict();
        } catch (RuleViolation) {
            return $this->ownedSessionsResponder->useLogout();
        }

        return $this->ownedSessionsResponder->revoked();
    }
}
