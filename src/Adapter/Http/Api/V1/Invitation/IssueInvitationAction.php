<?php

declare(strict_types=1);

namespace App\Adapter\Http\Api\V1\Invitation;

use App\Adapter\Http\Account\AccountActionSecurity;
use App\Adapter\Http\Account\AccountBodyRules;
use App\Adapter\Http\Account\AccountInput;
use App\Adapter\Http\Attribute\OpenApiOperation;
use App\Adapter\Http\Attribute\RequiresPermission;
use App\Adapter\Http\Responder\Api\V1\Invitation\InvitationResponder;
use Fight\AccessControl\Domain\AccessControl\User\Command\InvitePendingUser;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\Common\Adapter\Http\Error\SafeHttpFailure;
use Fight\Common\Adapter\Persistence\Doctrine\Exception\DbalTransactionOutcomeUncertain;
use Fight\Common\Application\Attribute\Validation;
use Fight\Common\Application\Messaging\Command\CommandBus;
use Fight\Common\Domain\Exception\DomainException;
use Fight\Common\Domain\Value\Internet\EmailAddress;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Class IssueInvitationAction
 */
#[RequiresPermission('INVITE_USERS')]
final readonly class IssueInvitationAction
{
    /**
     * Constructs IssueInvitationAction
     */
    public function __construct(private CommandBus $commandBus, private InvitationResponder $invitationResponder)
    {
    }

    /**
     * Issues an ordinary invitation for an admitted inviter
     */
    #[OpenApiOperation('account_invitation_issue', 'Issue an ordinary invitation.', InvitationResponder::class, [
        'email' => ['type' => 'string', 'format' => 'email', 'minLength' => 1, 'maxLength' => 254]
    ])]
    #[Validation(rules: [AccountBodyRules::EMAIL, AccountBodyRules::EMAIL_WITHOUT_NULL_BYTE])]
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $actor = AccountActionSecurity::principal($request)->userId();
        /** @var array{email: string} $input */
        $input = $request->getAttribute(AccountInput::class);
        try {
            $email = EmailAddress::fromString($input['email']);
        } catch (DomainException) {
            throw SafeHttpFailure::badRequest();
        }

        $userId = UserId::generate();
        try {
            $this->commandBus->execute(new InvitePendingUser($actor, $userId, $email));
        } catch (DbalTransactionOutcomeUncertain) {
            return $this->invitationResponder->respond($userId, uncertain: true);
        }

        return $this->invitationResponder->respond($userId);
    }
}
