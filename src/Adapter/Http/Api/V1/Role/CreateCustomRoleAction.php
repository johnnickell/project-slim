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
use Fight\AccessControl\Domain\AccessControl\Role\Command\CreateCustomRole;
use Fight\AccessControl\Domain\AccessControl\Role\RoleId;
use Fight\Common\Application\Attribute\Validation;
use Fight\Common\Application\Messaging\Command\CommandBus;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Class CreateCustomRoleAction
 */
#[RequiresPermission('CREATE_ROLES')]
final readonly class CreateCustomRoleAction
{
    /**
     * Constructs CreateCustomRoleAction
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
     * Creates a Role with no assigned Permissions and returns its identifier after commit
     */
    #[OpenApiOperation('account_role_create', 'Create a custom Role.', RoleWriteResponder::class, [
        'name' => OpenApiOperation::ROLE_NAME
    ])]
    #[Validation(rules: [CatalogInput::NAME_RULE])]
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        /** @var array{name: string} $input */
        $input = $request->getAttribute(AccountInput::class);
        $roleId = RoleId::generate();
        $command = new CreateCustomRole(
            AccountActionSecurity::principal($request)->userId(),
            $roleId,
            CatalogInput::roleName($input['name'])
        );

        ($this->fenceRoleWrite)();
        $this->commandBus->execute($command);

        return $this->roleWriteResponder->respond($roleId);
    }
}
