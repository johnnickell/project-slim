<?php

declare(strict_types=1);

namespace App\Adapter\Http\Api\V1\Auth;

use App\Adapter\Http\Account\AccountBodyRules;
use App\Adapter\Http\Account\AccountInput;
use App\Adapter\Http\Responder\Api\V1\Auth\AuthResponder;
use App\Adapter\Persistence\Account\CurrentAccountPrincipal;
use Closure;
use Fight\AccessControl\Application\AccessControl\User\PasswordManagement;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\Common\Adapter\Http\Error\SafeHttpFailure;
use Fight\Common\Application\Attribute\Validation;
use Fight\Common\Application\Error\Exception\AuthenticationRequired;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Class ChangePasswordAction
 */
final readonly class ChangePasswordAction
{
    /**
     * Constructs ChangePasswordAction
     *
     * @phpstan-param Closure(Closure(): void): PasswordManagement $admittedPasswords
     */
    public function __construct(
        private CurrentAccountPrincipal $principal,
        private Closure $admittedPasswords,
        private AuthResponder $authResponder
    ) {
    }

    /**
     * Changes only the live caller's password, checking session authority under the writer fence
     */
    #[Validation(formName: 'password_change', rules: [
        AccountBodyRules::CURRENT_PASSWORD,
        AccountBodyRules::CURRENT_PASSWORD_WITHOUT_NULL_BYTE,
        AccountBodyRules::NEW_PASSWORD,
        AccountBodyRules::PASSWORD_WITHOUT_NULL_BYTE,
        AccountBodyRules::CONFIRMATION,
        AccountBodyRules::CONFIRMATION_WITHOUT_NULL_BYTE
    ])]
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $accessToken = AccountInput::bearer($request);
        $target = UserId::fromString($this->principal->read($accessToken)['user_id']);
        $passwords = ($this->admittedPasswords)(function () use ($accessToken): void {
            try {
                $this->principal->read($accessToken);
            } catch (AuthenticationRequired) {
                throw SafeHttpFailure::authenticationRequired('Bearer');
            }
        });
        /** @var array{current_password: string, password: string} $input */
        $input = $request->getAttribute(AccountInput::class);
        try {
            $passwords->changePassword($target, $input['current_password'], $input['password']);
        } catch (AuthenticationRequired) {
            // A rejected current password does not retire a still-valid session.
            throw SafeHttpFailure::badRequest();
        }

        return $this->authResponder->passwordChanged();
    }
}
