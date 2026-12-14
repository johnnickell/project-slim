<?php

declare(strict_types=1);

namespace App\Adapter\Http\Api\V1\Auth;

use App\Adapter\Http\Account\AccountCookies;
use App\Adapter\Http\Responder\Api\V1\Auth\AuthResponder;
use Fight\AccessControl\Application\AccessControl\RefreshSession\SessionLifecycle;
use Fight\Common\Application\Attribute\Validation;
use Fight\Common\Application\Error\Exception\AuthenticationRequired;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Class LogoutAction
 */
final readonly class LogoutAction
{
    /**
     * Constructs LogoutAction
     */
    public function __construct(private SessionLifecycle $sessionLifecycle, private AuthResponder $authResponder)
    {
    }

    /**
     * Revokes the current cookie-selected session and clears both owned cookies
     */
    #[Validation]
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $refreshCredential = AccountCookies::read($request, AccountCookies::REFRESH);
        if ($refreshCredential === null) {
            return $this->authResponder->signedOut(false);
        }

        try {
            $this->sessionLifecycle->logout($refreshCredential);
        } catch (AuthenticationRequired) {
            return $this->authResponder->signedOut(false);
        }

        return $this->authResponder->signedOut(true);
    }
}
