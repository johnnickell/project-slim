<?php

declare(strict_types=1);

namespace App\Adapter\Http\Api\V1\Auth;

use App\Adapter\Http\Account\AccountCookies;
use App\Adapter\Http\Account\BrowserCsrf;
use App\Adapter\Http\Responder\Api\V1\Auth\AuthResponder;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Class CsrfAction
 */
final readonly class CsrfAction
{
    /**
     * Constructs CsrfAction
     */
    public function __construct(private BrowserCsrf $browserCsrf, private AuthResponder $authResponder)
    {
    }

    /**
     * Issues a browser proof without authenticating the browser or a user
     */
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $existingNonce = AccountCookies::read($request, AccountCookies::NONCE);
        $nonce = $existingNonce ?? bin2hex(random_bytes(32));

        return $this->authResponder->csrf($this->browserCsrf->issue($nonce), $existingNonce === null ? $nonce : null);
    }
}
