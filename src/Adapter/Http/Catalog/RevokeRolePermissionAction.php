<?php

declare(strict_types=1);

namespace App\Adapter\Http\Catalog;

use App\Adapter\Http\Account\AccountActionSecurity;
use App\Adapter\Http\Account\AccountInput;
use App\Adapter\Http\Account\AccountResponder;
use App\Adapter\Http\Attribute\OpenApiOperation;
use App\Adapter\Http\Attribute\RequiresPermission;
use App\Adapter\Persistence\Account\CurrentRoleWriteAuthority;
use Fight\AccessControl\Domain\AccessControl\Permission\PermissionId;
use Fight\AccessControl\Domain\AccessControl\Role\Command\RevokePermissionFromCustomRole;
use Fight\AccessControl\Domain\AccessControl\Role\RoleId;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Class RevokeRolePermissionAction
 */
#[RequiresPermission('MANAGE_ROLE_PERMISSIONS')]
final readonly class RevokeRolePermissionAction
{
    /**
     * Constructs RevokeRolePermissionAction
     */
    public function __construct(private CurrentRoleWriteAuthority $writes, private AccountResponder $response)
    {
    }

    /**
     * Revokes one Permission at the confirmed Role revision
     */
    #[OpenApiOperation('account_role_revoke', 'Remove one Permission from a custom Role.', AccountResponder::class, [
        'expected_revision' => OpenApiOperation::ROLE_REVISION,
        'confirm'           => OpenApiOperation::CONFIRMED
    ], ['roleId', 'permissionId'])]
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        /** @var array{expected_revision: string, confirm: true} $input */
        $input = $request->getAttribute(AccountInput::class);
        $command = new RevokePermissionFromCustomRole(
            AccountActionSecurity::principal($request)->userId,
            RoleId::fromString(CatalogInput::id($request, 'roleId')),
            PermissionId::fromString(CatalogInput::id($request, 'permissionId')),
            CatalogInput::roleRevision($input['expected_revision'])
        );
        $revision = $this->writes->dispatch($command, AccountInput::bearer($request));

        return $this->response->respond(['revision' => $revision->toString()]);
    }
}
