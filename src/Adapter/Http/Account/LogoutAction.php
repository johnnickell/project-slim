<?php

declare(strict_types=1);

namespace App\Adapter\Http\Account;

use Fight\AccessControl\Application\AccessControl\RefreshSession\SessionLifecycle;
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
    public function __construct(private SessionLifecycle $sessions, private AccountResponder $response)
    {
    }

    /**
     * Revokes the current cookie-selected session and clears both owned cookies
     */
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $credential = AccountCookies::read($request, AccountCookies::REFRESH);
        if ($credential === null) {
            return $this->response->signedOut(false);
        }

        try {
            $this->sessions->logout($credential);
        } catch (AuthenticationRequired) {
            return $this->response->signedOut(false);
        }

        return $this->response->signedOut(true);
    }
}
