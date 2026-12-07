<?php

declare(strict_types=1);

namespace App\Adapter\Http\Account;

use Fight\AccessControl\Application\AccessControl\User\Authentication\UserAuthentication;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Class ActivateAction
 */
final readonly class ActivateAction
{
    /**
     * Constructs ActivateAction
     */
    public function __construct(private UserAuthentication $authentication, private AccountResponder $response)
    {
    }

    /**
     * Completes a persisted pending invitation using validated input
     */
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        /** @var array{user_id: string, credential: string, password: string} $input */
        $input = $request->getAttribute(AccountInput::class);

        return $this->response->session($this->authentication->activate(
            UserId::fromString($input['user_id']),
            $input['credential'],
            $input['password']
        ), true);
    }
}
