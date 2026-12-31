<?php

declare(strict_types=1);

namespace App\Adapter\Http\Api\V1\Auth;

use App\Adapter\Http\Account\AccountBodyRules;
use App\Adapter\Http\Account\AccountInput;
use App\Adapter\Http\Responder\Api\V1\Auth\AuthResponder;
use Fight\AccessControl\Application\AccessControl\User\PasswordManagement;
use Fight\AccessControl\Domain\AccessControl\Audit\AnonymousId;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\Common\Application\Attribute\Validation;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Class CompletePasswordResetAction
 */
final readonly class CompletePasswordResetAction
{
    /**
     * Constructs CompletePasswordResetAction
     */
    public function __construct(private PasswordManagement $passwords, private AuthResponder $authResponder)
    {
    }

    /**
     * Uses recovery authority and retires the account's existing sessions without creating one
     */
    #[Validation(formName: 'password_reset_completion', rules: AccountBodyRules::CREDENTIAL_COMPLETION)]
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        /** @var array{user_id: string, credential: string, password: string} $input */
        $input = $request->getAttribute(AccountInput::class);
        $this->passwords->resetPassword(
            UserId::fromString($input['user_id']),
            $input['credential'],
            $input['password'],
            AnonymousId::generate()
        );

        return $this->authResponder->resetCompleted();
    }
}
