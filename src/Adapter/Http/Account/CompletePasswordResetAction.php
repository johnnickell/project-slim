<?php

declare(strict_types=1);

namespace App\Adapter\Http\Account;

use Fight\AccessControl\Application\AccessControl\User\PasswordManagement;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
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
    public function __construct(private PasswordManagement $passwords, private AccountResponder $response)
    {
    }

    /**
     * Uses recovery authority and retires the account's existing sessions without creating one
     */
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        /** @var array{user_id: string, credential: string, password: string} $input */
        $input = $request->getAttribute(AccountInput::class);
        $this->passwords->resetPassword(
            UserId::fromString($input['user_id']),
            $input['credential'],
            $input['password']
        );

        return $this->response->respond(['completed' => true]);
    }
}
