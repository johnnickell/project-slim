<?php

declare(strict_types=1);

namespace App\Adapter\Http\Api\V1\Auth;

use App\Adapter\Http\Account\AccountBodyRules;
use App\Adapter\Http\Account\AccountInput;
use App\Adapter\Http\Responder\Api\V1\Auth\AuthResponder;
use Fight\AccessControl\Application\AccessControl\User\Authentication\UserAuthentication;
use Fight\AccessControl\Domain\AccessControl\Audit\AnonymousId;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\Common\Application\Attribute\Validation;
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
    public function __construct(private UserAuthentication $authentication, private AuthResponder $authResponder)
    {
    }

    /**
     * Completes a persisted pending invitation using validated input
     */
    #[Validation(formName: 'invitation_activation', rules: AccountBodyRules::CREDENTIAL_COMPLETION)]
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        /** @var array{user_id: string, credential: string, password: string} $input */
        $input = $request->getAttribute(AccountInput::class);

        return $this->authResponder->session($this->authentication->activate(
            UserId::fromString($input['user_id']),
            $input['credential'],
            $input['password'],
            actorId: AnonymousId::generate()
        ), true);
    }
}
