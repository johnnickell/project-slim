<?php

declare(strict_types=1);

namespace App\Adapter\Http\Api\V1\Role;

use App\Adapter\Http\Account\AccountActionSecurity;
use App\Adapter\Http\Account\AccountInput;
use App\Adapter\Http\Attribute\OpenApiOperation;
use App\Adapter\Http\Attribute\RequiresPermission;
use App\Adapter\Http\Catalog\CatalogInput;
use App\Adapter\Http\Catalog\RoleWritePredecessor;
use App\Adapter\Http\Responder\Api\V1\Role\RoleWriteResponder;
use Closure;
use Fight\AccessControl\Domain\AccessControl\Permission\PermissionId;
use Fight\AccessControl\Domain\AccessControl\Role\Command\RevokePermissionFromCustomRole;
use Fight\AccessControl\Domain\AccessControl\Role\RoleId;
use Fight\AccessControl\Domain\AccessControl\Role\RoleRepository;
use Fight\Common\Application\Attribute\Validation;
use Fight\Common\Application\Messaging\Command\CommandBus;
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
     *
     * @phpstan-param Closure(): void $fenceRoleWrite
     */
    public function __construct(
        private CommandBus $commandBus,
        private RoleRepository $roleRepository,
        private RoleWriteResponder $roleWriteResponder,
        private Closure $fenceRoleWrite
    ) {
    }

    /**
     * Revokes one Permission at the confirmed Role revision
     */
    #[OpenApiOperation('account_role_revoke', 'Remove one Permission from a custom Role.', RoleWriteResponder::class, [
        'expected_revision' => OpenApiOperation::ROLE_REVISION,
        'confirm'           => OpenApiOperation::CONFIRMED
    ], ['roleId', 'permissionId'])]
    #[Validation(rules: [CatalogInput::REVISION_RULE, CatalogInput::CONFIRM_RULE])]
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        /** @var array{expected_revision: string, confirm: true} $input */
        $input = $request->getAttribute(AccountInput::class);
        $command = new RevokePermissionFromCustomRole(
            AccountActionSecurity::principal($request)->userId(),
            RoleId::fromString(CatalogInput::id($request, 'roleId')),
            PermissionId::fromString(CatalogInput::id($request, 'permissionId')),
            CatalogInput::roleRevision($input['expected_revision'])
        );
        ($this->fenceRoleWrite)();
        $revision = $command->getExpectedRevision();
        $role = RoleWritePredecessor::read($this->roleRepository, $command->getRoleId(), $revision);
        $this->commandBus->execute($command);

        $committedRevision = $role->hasPermission($command->getPermissionId()) ? $revision->next() : $revision;

        return $this->roleWriteResponder->respond($committedRevision);
    }
}
