<?php

declare(strict_types=1);

namespace App\Adapter\Http\Responder\Api\V1\Role;

use App\Adapter\Http\Attribute\OpenApiOperation;
use App\Adapter\Http\Attribute\OpenApiResponse;
use App\Adapter\Http\Responder\Api\V1\AccountResponder;
use Fight\AccessControl\Domain\AccessControl\Role\RoleId;
use Fight\AccessControl\Domain\AccessControl\Role\RoleRevision;
use Psr\Http\Message\ResponseInterface;

/**
 * Class RoleWriteResponder
 */
final readonly class RoleWriteResponder
{
    /**
     * Constructs RoleWriteResponder
     */
    public function __construct(private AccountResponder $accountResponder)
    {
    }

    /**
     * Returns a created identifier, a committed membership revision or a completed removal
     */
    #[OpenApiResponse('account_role_create', 201, [
        'type'                 => 'object',
        'required'             => ['role_id'],
        'properties'           => ['role_id' => OpenApiOperation::UUID],
        'additionalProperties' => false
    ], OpenApiResponse::ROLE_WRITE_FAILURES + [409 => 'Reserved or duplicate Role name, or write conflict.'])]
    #[OpenApiResponse('account_role_remove', 200, ['type' => 'null'], OpenApiResponse::ROLE_WRITE_FAILURES + [
        404 => 'Role not found.',
        409 => 'Stale revision, managed or assigned Role, or write conflict.'
    ])]
    #[OpenApiResponse('account_role_grant', 200, [
        'type'                 => 'object',
        'required'             => ['revision'],
        'properties'           => ['revision' => OpenApiOperation::ROLE_REVISION],
        'additionalProperties' => false
    ], OpenApiResponse::ROLE_WRITE_FAILURES + [
        404 => 'Role or Permission not found.',
        409 => 'Stale revision, managed Role, ineligible Permission or write conflict.'
    ])]
    #[OpenApiResponse('account_role_revoke', 200, [
        'type'                 => 'object',
        'required'             => ['revision'],
        'properties'           => ['revision' => OpenApiOperation::ROLE_REVISION],
        'additionalProperties' => false
    ], OpenApiResponse::ROLE_WRITE_FAILURES + [
        404 => 'Role or Permission not found.',
        409 => 'Stale revision, managed Role or write conflict.'
    ])]
    public function respond(RoleId|RoleRevision|null $result = null): ResponseInterface
    {
        return match (true) {
            $result instanceof RoleId => $this->accountResponder->respond(['role_id' => $result->toString()], 201),
            $result instanceof RoleRevision => $this->accountResponder->respond(['revision' => $result->toString()]),
            default => $this->accountResponder->respond()
        };
    }
}
