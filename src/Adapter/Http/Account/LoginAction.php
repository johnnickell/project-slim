<?php

declare(strict_types=1);

namespace App\Adapter\Http\Account;

use Fight\AccessControl\Application\AccessControl\User\Authentication\UserAuthentication;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Class LoginAction
 */
final readonly class LoginAction
{
    /**
     * Constructs LoginAction
     */
    public function __construct(private UserAuthentication $authentication, private AccountResponder $response)
    {
    }

    /**
     * Authenticates validated credentials and creates a new server session
     */
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        /** @var array{email: string, password: string, remember: bool} $input */
        $input = $request->getAttribute(AccountInput::class);

        return $this->response->session($this->authentication->login(
            $input['email'],
            $input['password'],
            $input['remember']
        ), true);
    }
}
