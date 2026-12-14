<?php

declare(strict_types=1);

namespace App\Adapter\Http\Responder\Api\V1\Auth;

use App\Adapter\Http\Account\AccountCookies;
use App\Adapter\Http\Responder\Api\V1\AccountResponder;
use Fight\AccessControl\Application\AccessControl\User\Security\TokenSet;
use Fight\Common\Adapter\Http\Error\SafeHttpErrorPolicy;
use Fight\Common\Adapter\Http\Error\SafeHttpFailure;
use Fight\Common\Adapter\Http\Psr17\JSendResponseFactory;
use Psr\Http\Message\ResponseInterface;
use SensitiveParameter;

/**
 * Class AuthResponder
 */
final readonly class AuthResponder
{
    /**
     * Constructs AuthResponder
     */
    public function __construct(
        private AccountResponder $accountResponder,
        private JSendResponseFactory $responseFactory
    ) {
    }

    /**
     * Returns a browser proof and sets the private nonce only when newly issued
     *
     * @param array{proof: string, expires_at: int} $proof
     */
    public function csrf(array $proof, #[SensitiveParameter] ?string $newNonce): ResponseInterface
    {
        $response = $this->accountResponder->respond($proof);

        return $newNonce === null ? $response : $response->withAddedHeader(
            'Set-Cookie',
            AccountCookies::header(AccountCookies::NONCE, $newNonce)
        );
    }

    /**
     * Returns a reset acknowledgment without exposing delivery or account existence
     */
    public function resetRequested(): ResponseInterface
    {
        return $this->accountResponder->respond(['accepted' => true]);
    }

    /**
     * Returns a reset confirmation without issuing new browser authority
     */
    public function resetCompleted(): ResponseInterface
    {
        return $this->accountResponder->respond(['completed' => true]);
    }

    /**
     * Clears browser authority after a password change
     */
    public function passwordChanged(): ResponseInterface
    {
        return $this->clearCookies($this->accountResponder->respond(['changed' => true]));
    }

    /**
     * Returns only memory authority in the body; refresh authority stays in its HttpOnly cookie
     */
    public function session(#[SensitiveParameter] TokenSet $tokens, bool $established): ResponseInterface
    {
        $expires = $tokens->getAccessTokenExpiresAt()->getTimestamp();
        $response = $this->accountResponder->respond([
            'access_token' => $tokens->getAccessToken()->toString(),
            'issued_at'    => $expires - 900,
            'expires_at'   => $expires
        ])->withAddedHeader('Set-Cookie', AccountCookies::header(
            AccountCookies::REFRESH,
            $tokens->getRefreshCredential()->toString(),
            $tokens->isRemembered() ? $tokens->getRefreshExpiresAt()->getTimestamp() : null
        ));

        return $established ? $response->withAddedHeader(
            'Set-Cookie',
            AccountCookies::header(AccountCookies::NONCE, bin2hex(random_bytes(32)))
        ) : $response;
    }

    /**
     * Clears exactly the owned cookies whether a terminal session is absent or has been revoked
     */
    public function signedOut(bool $authorized): ResponseInterface
    {
        if ($authorized) {
            $response = $this->accountResponder->respond();
        } else {
            [$status, $body, $headers] = new SafeHttpErrorPolicy()->present(
                SafeHttpFailure::authenticationRequired('Bearer')
            );
            $response = $this->responseFactory->fromEnvelope($body, $status, $headers);
        }

        return $this->clearCookies($response);
    }

    /**
     * Clears only this host's refresh and nonce cookies
     */
    private function clearCookies(ResponseInterface $response): ResponseInterface
    {
        return $response->withAddedHeader('Set-Cookie', AccountCookies::header(AccountCookies::REFRESH, '', 0))
            ->withAddedHeader('Set-Cookie', AccountCookies::header(AccountCookies::NONCE, '', 0));
    }
}
