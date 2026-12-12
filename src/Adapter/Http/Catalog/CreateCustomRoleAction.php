<?php

declare(strict_types=1);

namespace App\Adapter\Http\Catalog;

use App\Adapter\Http\Account\AccountActionSecurity;
use App\Adapter\Http\Account\AccountInput;
use App\Adapter\Http\Account\AccountResponder;
use App\Adapter\Http\Attribute\OpenApiOperation;
use App\Adapter\Http\Attribute\RequiresPermission;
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
        private AccountResponder $accountResponder,
        private Closure $fenceRoleWrite
    ) {
    }

    /**
     * Creates a Role with no assigned Permissions and returns its identifier after commit
     */
    #[OpenApiOperation('account_role_create', 'Create a custom Role.', AccountResponder::class, [
        'name' => OpenApiOperation::ROLE_NAME
    ])]
    #[Validation(rules: [CatalogInput::NAME_RULE])]
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        /** @var array{name: string} $input */
        $input = $request->getAttribute(AccountInput::class);
        $id = RoleId::generate();
        $command = new CreateCustomRole(
            AccountActionSecurity::principal($request)->userId,
            $id,
            CatalogInput::roleName($input['name'])
        );

        ($this->fenceRoleWrite)();
        $this->commandBus->execute($command);

        return $this->accountResponder->respond(['role_id' => $id->toString()], 201);
    }
}
