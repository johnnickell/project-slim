<?php

declare(strict_types=1);

namespace App\Adapter\Http\Api\V1\Auth;

use App\Adapter\Http\Account\AccountBodyRules;
use App\Adapter\Http\Account\AccountInput;
use App\Adapter\Http\Responder\Api\V1\Auth\AuthResponder;
use Fight\AccessControl\Domain\AccessControl\PasswordResetGrant\Command\RequestPasswordReset;
use Fight\Common\Adapter\Http\Error\SafeHttpFailure;
use Fight\Common\Application\Attribute\Validation;
use Fight\Common\Application\Error\Exception\StateConflict;
use Fight\Common\Application\Messaging\Command\CommandBus;
use Fight\Common\Domain\Exception\DomainException;
use Fight\Common\Domain\Value\Internet\EmailAddress;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Class RequestPasswordResetAction
 */
final readonly class RequestPasswordResetAction
{
    /**
     * Constructs RequestPasswordResetAction
     */
    public function __construct(private CommandBus $commandBus, private AuthResponder $authResponder)
    {
    }

    /**
     * Handles a recovery request without disclosing eligibility or delivery
     */
    #[Validation(formName: 'password_reset_request', rules: [
        AccountBodyRules::EMAIL,
        AccountBodyRules::EMAIL_WITHOUT_NULL_BYTE
    ])]
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        /** @var array{email: string} $input */
        $input = $request->getAttribute(AccountInput::class);
        try {
            $email = EmailAddress::fromString($input['email']);
        } catch (DomainException) {
            throw SafeHttpFailure::badRequest();
        }

        try {
            $this->commandBus->execute(new RequestPasswordReset($email));
        } catch (StateConflict) {
            // An intervening recovery or authority change is not public account information.
        }

        return $this->authResponder->resetRequested();
    }
}
