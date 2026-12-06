<?php

declare(strict_types=1);

namespace App\Adapter\Http\Account;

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
    public function __construct(private BrowserCsrf $csrf, private AccountResponder $response)
    {
    }

    /**
     * Issues a browser proof without authenticating the browser or a user
     */
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $existing = AccountCookies::read($request, AccountCookies::NONCE);
        $nonce = $existing ?? bin2hex(random_bytes(32));
        $response = $this->response->respond($this->csrf->issue($nonce));

        return $existing === null ? $response->withAddedHeader(
            'Set-Cookie',
            AccountCookies::header(AccountCookies::NONCE, $nonce)
        ) : $response;
    }
}
