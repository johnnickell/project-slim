<?php

declare(strict_types=1);

namespace App\Adapter\Http\Account;

use App\Adapter\Http\Attribute\OpenApiOperation;
use App\Adapter\Http\Attribute\OpenApiResponse;
use Fight\AccessControl\Application\AccessControl\User\Security\TokenSet;
use Fight\Common\Adapter\Http\Error\SafeHttpErrorPolicy;
use Fight\Common\Adapter\Http\Error\SafeHttpFailure;
use Fight\Common\Adapter\Http\Psr17\JSendResponseFactory;
use Fight\Common\Application\Http\JSend\JSendEnvelope;
use Fight\Common\Domain\Type\Arrayable;
use Psr\Http\Message\ResponseInterface;
use SensitiveParameter;

/**
 * Class AccountResponder
 */
final readonly class AccountResponder
{
    /**
     * Constructs AccountResponder
     */
    public function __construct(private JSendResponseFactory $responses)
    {
    }

    /**
     * Sends an explicit public projection in the browser API envelope
     *
     * @param array<string, mixed>|null $data
     */
    #[OpenApiResponse('account_role_create', 201, [
        'type'                 => 'object',
        'required'             => ['role_id'],
        'properties'           => ['role_id' => OpenApiOperation::UUID],
        'additionalProperties' => false
    ], OpenApiResponse::ROLE_WRITE_FAILURES + [409 => 'Reserved or duplicate Role name, or write conflict.'])]
    #[OpenApiResponse('account_role_remove', 200, ['type' => 'null'], OpenApiResponse::ROLE_WRITE_FAILURES + [
        404 => 'Role not found.',
        409 => 'Stale revision, managed or assigned Role, or write conflict.'
    ])]
    #[OpenApiResponse('account_role_grant', 200, [
        'type'                 => 'object',
        'required'             => ['revision'],
        'properties'           => ['revision' => OpenApiOperation::ROLE_REVISION],
        'additionalProperties' => false
    ], OpenApiResponse::ROLE_WRITE_FAILURES + [
        404 => 'Role or Permission not found.',
        409 => 'Stale revision, managed Role, ineligible Permission or write conflict.'
    ])]
    #[OpenApiResponse('account_role_revoke', 200, [
        'type'                 => 'object',
        'required'             => ['revision'],
        'properties'           => ['revision' => OpenApiOperation::ROLE_REVISION],
        'additionalProperties' => false
    ], OpenApiResponse::ROLE_WRITE_FAILURES + [
        404 => 'Role or Permission not found.',
        409 => 'Stale revision, managed Role or write conflict.'
    ])]
    public function respond(#[SensitiveParameter] ?array $data = null, int $status = 200): ResponseInterface
    {
        $view = $data === null ? null : new readonly class ($data) implements Arrayable {
            /**
             * Constructs the public response data
             *
             * @param array<string, mixed> $data
             */
            public function __construct(#[SensitiveParameter] private array $data)
            {
            }

            /**
             * @inheritDoc
             */
            public function toArray(): array
            {
                return $this->data;
            }
        };

        return $this->responses->fromEnvelope(JSendEnvelope::success($view), $status, ['Cache-Control' => 'no-store']);
    }

    /**
     * Returns an instruction to sign out of the current session instead
     */
    public function useLogout(): ResponseInterface
    {
        $intent = new readonly class implements Arrayable {
            /**
             * @inheritDoc
             */
            public function toArray(): array
            {
                return ['intent' => 'use_logout'];
            }
        };

        return $this->responses->fromEnvelope(JSendEnvelope::fail($intent), 409, ['Cache-Control' => 'no-store']);
    }

    /**
     * Returns only memory authority in the body; refresh authority stays in its HttpOnly cookie
     */
    public function session(#[SensitiveParameter] TokenSet $tokens, bool $established): ResponseInterface
    {
        $expires = $tokens->getAccessTokenExpiresAt()->getTimestamp();
        $response = $this->respond([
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
            $response = $this->respond();
        } else {
            [$status, $body, $headers] = new SafeHttpErrorPolicy()->present(
                SafeHttpFailure::authenticationRequired('Bearer')
            );
            $response = $this->responses->fromEnvelope($body, $status, $headers);
        }

        return $this->clearCookies($response);
    }

    /**
     * Clears only this host's refresh and nonce cookies
     */
    public function clearCookies(ResponseInterface $response): ResponseInterface
    {
        return $response->withAddedHeader('Set-Cookie', AccountCookies::header(AccountCookies::REFRESH, '', 0))
            ->withAddedHeader('Set-Cookie', AccountCookies::header(AccountCookies::NONCE, '', 0));
    }
}
