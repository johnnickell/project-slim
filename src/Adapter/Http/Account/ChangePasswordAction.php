<?php

declare(strict_types=1);

namespace App\Adapter\Http\Account;

use App\Adapter\Persistence\Account\CurrentAccountPrincipal;
use Closure;
use Fight\AccessControl\Application\AccessControl\User\PasswordManagement;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\Common\Adapter\Http\Error\SafeHttpFailure;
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
        private AccountResponder $response
    ) {
    }

    /**
     * Changes only the live caller's password, checking session authority under the writer fence
     */
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $access = AccountInput::bearer($request);
        $target = UserId::fromString($this->principal->read($access)['user_id']);
        $passwords = ($this->admittedPasswords)(function () use ($access): void {
            try {
                $this->principal->read($access);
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

        return $this->response->clearCookies($this->response->respond(['changed' => true]));
    }
}
