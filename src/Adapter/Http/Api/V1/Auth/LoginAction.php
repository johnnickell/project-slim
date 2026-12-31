<?php

declare(strict_types=1);

namespace App\Adapter\Http\Api\V1\Auth;

use App\Adapter\Http\Account\AccountBodyRules;
use App\Adapter\Http\Account\AccountInput;
use App\Adapter\Http\Responder\Api\V1\Auth\AuthResponder;
use Fight\AccessControl\Application\AccessControl\User\Authentication\UserAuthentication;
use Fight\Common\Application\Attribute\Validation;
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
    public function __construct(private UserAuthentication $authentication, private AuthResponder $authResponder)
    {
    }

    /**
     * Authenticates validated credentials and creates a new server session
     */
    #[Validation(formName: 'login', rules: [
        AccountBodyRules::EMAIL,
        AccountBodyRules::EMAIL_WITHOUT_NULL_BYTE,
        AccountBodyRules::LOGIN_PASSWORD,
        AccountBodyRules::PASSWORD_WITHOUT_NULL_BYTE,
        AccountBodyRules::REMEMBER
    ])]
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        /** @var array{email: string, password: string, remember: bool} $input */
        $input = $request->getAttribute(AccountInput::class);

        return $this->authResponder->session($this->authentication->login(
            $input['email'],
            $input['password'],
            $input['remember']
        ), true);
    }
}
