<?php

declare(strict_types=1);

namespace App\Adapter\Http\Api\V1\Auth;

use App\Adapter\Http\Account\AccountCookies;
use App\Adapter\Http\Responder\Api\V1\Auth\AuthResponder;
use Fight\AccessControl\Application\AccessControl\RefreshSession\SessionLifecycle;
use Fight\Common\Application\Attribute\Validation;
use Fight\Common\Application\Error\Exception\AuthenticationRequired;
use Fight\Common\Application\Error\Exception\StateConflict;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Class RefreshAction
 */
final readonly class RefreshAction
{
    /**
     * Constructs RefreshAction
     */
    public function __construct(private SessionLifecycle $sessionLifecycle, private AuthResponder $authResponder)
    {
    }

    /**
     * Replaces refresh authority or reports the package's bounded conflict without cookies
     */
    #[Validation]
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $refreshCredential = AccountCookies::read($request, AccountCookies::REFRESH);
        if ($refreshCredential === null) {
            return $this->authResponder->signedOut(false);
        }

        try {
            $result = $this->sessionLifecycle->refresh($refreshCredential);
        // AccessControl v0.12.0 omits the terminal refusal from its refresh() @throws declaration.
        // @phpstan-ignore catch.neverThrown
        } catch (AuthenticationRequired) {
            return $this->authResponder->signedOut(false);
        }

        $tokens = $result->getTokenSet() ?? throw new StateConflict('Session refresh already advanced.');

        return $this->authResponder->session($tokens, false);
    }
}
