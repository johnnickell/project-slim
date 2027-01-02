<?php

declare(strict_types=1);

namespace App\Adapter\Http\Api\V1\Role;

use App\Adapter\Http\Account\AccountActionSecurity;
use App\Adapter\Http\Account\AccountInput;
use App\Adapter\Http\Attribute\OpenApiOperation;
use App\Adapter\Http\Attribute\RequiresPermission;
use App\Adapter\Http\Catalog\CatalogInput;
use App\Adapter\Http\Responder\Api\V1\Role\RoleWriteResponder;
use Closure;
use Fight\AccessControl\Domain\AccessControl\Role\Command\RemoveCustomRole;
use Fight\AccessControl\Domain\AccessControl\Role\RoleId;
use Fight\Common\Application\Attribute\Validation;
use Fight\Common\Application\Messaging\Command\CommandBus;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Class RemoveCustomRoleAction
 */
#[RequiresPermission('DELETE_ROLES')]
final readonly class RemoveCustomRoleAction
{
    /**
     * Constructs RemoveCustomRoleAction
     *
     * @phpstan-param Closure(): void $fenceRoleWrite
     */
    public function __construct(
        private CommandBus $commandBus,
        private RoleWriteResponder $roleWriteResponder,
        private Closure $fenceRoleWrite
    ) {
    }

    /**
     * Removes the confirmed current revision and only reports success after commit
     */
    #[OpenApiOperation('account_role_remove', 'Remove an unassigned custom Role.', RoleWriteResponder::class, [
        'expected_revision' => OpenApiOperation::ROLE_REVISION,
        'confirm'           => OpenApiOperation::CONFIRMED
    ], ['roleId'])]
    #[Validation(rules: [CatalogInput::REVISION_RULE, CatalogInput::CONFIRM_RULE])]
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        /** @var array{expected_revision: string, confirm: true} $input */
        $input = $request->getAttribute(AccountInput::class);
        $command = new RemoveCustomRole(
            AccountActionSecurity::principal($request)->userId(),
            RoleId::fromString(CatalogInput::id($request, 'roleId')),
            CatalogInput::roleRevision($input['expected_revision'])
        );

        ($this->fenceRoleWrite)();
        $this->commandBus->execute($command);

        return $this->roleWriteResponder->respond();
    }
}
