<?php

declare(strict_types=1);

namespace App\Adapter\Http\Api\V1\Role;

use App\Adapter\Http\Account\AccountActionSecurity;
use App\Adapter\Http\Account\AccountInput;
use App\Adapter\Http\Attribute\OpenApiOperation;
use App\Adapter\Http\Attribute\RequiresPermission;
use App\Adapter\Http\Catalog\CatalogInput;
use App\Adapter\Http\Catalog\RoleWritePredecessor;
use App\Adapter\Http\Responder\Api\V1\CatalogResponder;
use Closure;
use Fight\AccessControl\Domain\AccessControl\Role\Command\RenameCustomRole;
use Fight\AccessControl\Domain\AccessControl\Role\Query\RoleView;
use Fight\AccessControl\Domain\AccessControl\Role\RoleId;
use Fight\AccessControl\Domain\AccessControl\Role\RoleRepository;
use Fight\Common\Application\Attribute\Validation;
use Fight\Common\Application\Messaging\Command\CommandBus;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Class RenameCustomRoleAction
 */
#[RequiresPermission('UPDATE_ROLES')]
final readonly class RenameCustomRoleAction
{
    /**
     * Constructs RenameCustomRoleAction
     *
     * @phpstan-param Closure(): void $fenceRoleWrite
     */
    public function __construct(
        private CommandBus $commandBus,
        private RoleRepository $roleRepository,
        private CatalogResponder $catalogResponder,
        private Closure $fenceRoleWrite
    ) {
    }

    /**
     * Renames the exact displayed revision and returns the committed safe Role
     */
    #[OpenApiOperation('account_role_rename', 'Rename at the displayed Role revision.', CatalogResponder::class, [
        'name'              => OpenApiOperation::ROLE_NAME,
        'expected_revision' => OpenApiOperation::ROLE_REVISION
    ], ['roleId'])]
    #[Validation(rules: [CatalogInput::NAME_RULE, CatalogInput::REVISION_RULE])]
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        /** @var array{name: string, expected_revision: string} $input */
        $input = $request->getAttribute(AccountInput::class);
        $roleId = RoleId::fromString(CatalogInput::id($request, 'roleId'));
        $command = new RenameCustomRole(
            AccountActionSecurity::principal($request)->userId(),
            $roleId,
            CatalogInput::roleName($input['name']),
            CatalogInput::roleRevision($input['expected_revision'])
        );

        ($this->fenceRoleWrite)();
        $revision = $command->getExpectedRevision();
        $role = RoleWritePredecessor::read($this->roleRepository, $roleId, $revision);
        $this->commandBus->execute($command);

        return $this->catalogResponder->respond(new RoleView(
            $roleId,
            $command->getName(),
            $role->isManaged(),
            $role->getPermissionIds(),
            $role->getName()->equals($command->getName()) ? $revision : $revision->next()
        ));
    }
}
