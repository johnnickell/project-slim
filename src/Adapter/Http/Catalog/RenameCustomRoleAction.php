<?php

declare(strict_types=1);

namespace App\Adapter\Http\Catalog;

use App\Adapter\Http\Account\AccountActionSecurity;
use App\Adapter\Http\Account\AccountInput;
use App\Adapter\Http\Attribute\OpenApiOperation;
use App\Adapter\Http\Attribute\RequiresPermission;
use App\Adapter\Persistence\Account\CurrentRoleWriteAuthority;
use Fight\AccessControl\Domain\AccessControl\Role\Command\RenameCustomRole;
use Fight\AccessControl\Domain\AccessControl\Role\Query\GetRoleById;
use Fight\AccessControl\Domain\AccessControl\Role\Query\RoleView;
use Fight\AccessControl\Domain\AccessControl\Role\RoleId;
use Fight\Common\Application\Messaging\Query\QueryBus;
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
     */
    public function __construct(
        private CurrentRoleWriteAuthority $writes,
        private QueryBus $queryBus,
        private CatalogResponder $response
    ) {
    }

    /**
     * Renames the exact displayed revision and returns the current safe Role after commit
     */
    #[OpenApiOperation('account_role_rename', 'Rename at the displayed Role revision.', CatalogResponder::class, [
        'name'              => OpenApiOperation::ROLE_NAME,
        'expected_revision' => OpenApiOperation::ROLE_REVISION
    ], ['roleId'])]
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        /** @var array{name: string, expected_revision: string} $input */
        $input = $request->getAttribute(AccountInput::class);
        $id = RoleId::fromString(CatalogInput::id($request, 'roleId'));
        $command = new RenameCustomRole(
            AccountActionSecurity::principal($request)->userId,
            $id,
            CatalogInput::roleName($input['name']),
            CatalogInput::roleRevision($input['expected_revision'])
        );

        $this->writes->dispatch($command, AccountInput::bearer($request));

        // This is the safe response to the admitted write, not independent catalog read admission.
        /** @var RoleView $role */
        $role = $this->queryBus->fetch(new GetRoleById($id));

        return $this->response->respond($role);
    }
}
