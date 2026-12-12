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
use Fight\AccessControl\Domain\AccessControl\Role\Command\GrantPermissionToCustomRole;
use Fight\AccessControl\Domain\AccessControl\Role\RoleId;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Class GrantRolePermissionAction
 */
#[RequiresPermission('MANAGE_ROLE_PERMISSIONS')]
final readonly class GrantRolePermissionAction
{
    /**
     * Constructs GrantRolePermissionAction
     */
    public function __construct(private CurrentRoleWriteAuthority $writes, private AccountResponder $response)
    {
    }

    /**
     * Grants one eligible Permission at the confirmed Role revision
     */
    #[OpenApiOperation('account_role_grant', 'Grant one eligible Permission.', AccountResponder::class, [
        'expected_revision' => OpenApiOperation::ROLE_REVISION,
        'confirm'           => OpenApiOperation::CONFIRMED
    ], ['roleId', 'permissionId'])]
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        /** @var array{expected_revision: string, confirm: true} $input */
        $input = $request->getAttribute(AccountInput::class);
        $command = new GrantPermissionToCustomRole(
            AccountActionSecurity::principal($request)->userId,
            RoleId::fromString(CatalogInput::id($request, 'roleId')),
            PermissionId::fromString(CatalogInput::id($request, 'permissionId')),
            CatalogInput::roleRevision($input['expected_revision'])
        );
        $revision = $this->writes->dispatch($command, AccountInput::bearer($request));

        return $this->response->respond(['revision' => $revision->toString()]);
    }
}
