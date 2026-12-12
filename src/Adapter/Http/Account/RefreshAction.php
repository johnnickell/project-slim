<?php

declare(strict_types=1);

namespace App\Adapter\Http\Account;

use Fight\AccessControl\Application\AccessControl\RefreshSession\SessionLifecycle;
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
    public function __construct(private SessionLifecycle $sessions, private AccountResponder $response)
    {
    }

    /**
     * Replaces refresh authority or reports the package's bounded conflict without cookies
     */
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $credential = AccountCookies::read($request, AccountCookies::REFRESH);
        if ($credential === null) {
            return $this->response->signedOut(false);
        }

        try {
            $result = $this->sessions->refresh($credential);
        // AccessControl v0.12.0 omits the terminal refusal from its refresh() @throws declaration.
        // @phpstan-ignore catch.neverThrown
        } catch (AuthenticationRequired) {
            return $this->response->signedOut(false);
        }

        $tokens = $result->getTokenSet() ?? throw new StateConflict('Session refresh already advanced.');

        return $this->response->session($tokens, false);
    }
}
