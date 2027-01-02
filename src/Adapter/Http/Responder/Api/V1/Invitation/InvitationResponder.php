<?php

declare(strict_types=1);

namespace App\Adapter\Http\Responder\Api\V1\Invitation;

use App\Adapter\Http\Attribute\OpenApiOperation;
use App\Adapter\Http\Attribute\OpenApiResponse;
use App\Adapter\Http\Responder\Api\V1\AccountResponder;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\Common\Adapter\Http\Psr17\JSendResponseFactory;
use Fight\Common\Application\Http\JSend\JSendEnvelope;
use Fight\Common\Domain\Type\Arrayable;
use Psr\Http\Message\ResponseInterface;

/**
 * Class InvitationResponder
 */
final readonly class InvitationResponder
{
    private const array RECORD = [
        'type'                 => 'object',
        'required'             => ['user_id'],
        'properties'           => ['user_id' => OpenApiOperation::UUID],
        'additionalProperties' => false
    ];

    /**
     * Constructs InvitationResponder
     */
    public function __construct(
        private AccountResponder $accountResponder,
        private JSendResponseFactory $responseFactory
    ) {
    }

    /**
     * Reports confirmed intake, not email receipt, or preserves the identifier for independent inspection
     */
    #[OpenApiResponse('account_invitation_issue', 202, self::RECORD, [
        400 => 'Expected a valid email and no other fields.',
        401 => 'Current Bearer authentication required. Includes WWW-Authenticate: Bearer.',
        403 => 'INVITE_USERS absent, or Origin or query input refused.',
        409 => 'Invitation email already claimed or a concurrent state conflict.',
        413 => 'JSON body exceeds the allowed size.',
        415 => 'Expected application/json.',
        500 => 'Internal server error.',
        503 => 'Intake could not be confirmed. Do not retry issuance. Use the original ID for authorized inspection.'
    ], failureData: [503 => self::RECORD])]
    public function respond(UserId $userId, bool $uncertain = false): ResponseInterface
    {
        if (!$uncertain) {
            return $this->accountResponder->respond(['user_id' => $userId->toString()], 202);
        }

        $record = new readonly class ($userId) implements Arrayable {
            /**
             * Constructs the public record reference
             */
            public function __construct(private UserId $userId)
            {
            }

            /**
             * @inheritDoc
             */
            public function toArray(): array
            {
                return ['user_id' => $this->userId->toString()];
            }
        };

        return $this->responseFactory->fromEnvelope(JSendEnvelope::error(
            'Intake unconfirmed. Do not retry issuance. Use the original User ID for authorized inspection.',
            $record
        ), 503, ['Cache-Control' => 'no-store']);
    }
}
