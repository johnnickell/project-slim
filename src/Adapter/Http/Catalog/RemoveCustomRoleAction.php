<?php

declare(strict_types=1);

namespace App\Adapter\Http\Catalog;

use App\Adapter\Http\Account\AccountActionSecurity;
use App\Adapter\Http\Account\AccountInput;
use App\Adapter\Http\Account\AccountResponder;
use App\Adapter\Http\Attribute\OpenApiOperation;
use App\Adapter\Http\Attribute\RequiresPermission;
use App\Adapter\Persistence\Account\CurrentRoleWriteAuthority;
use Fight\AccessControl\Domain\AccessControl\Role\Command\RemoveCustomRole;
use Fight\AccessControl\Domain\AccessControl\Role\RoleId;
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
     */
    public function __construct(private CurrentRoleWriteAuthority $writes, private AccountResponder $response)
    {
    }

    /**
     * Removes the confirmed current revision and only reports success after commit
     */
    #[OpenApiOperation('account_role_remove', 'Remove an unassigned custom Role.', AccountResponder::class, [
        'expected_revision' => OpenApiOperation::ROLE_REVISION,
        'confirm'           => OpenApiOperation::CONFIRMED
    ], ['roleId'])]
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        /** @var array{expected_revision: string, confirm: true} $input */
        $input = $request->getAttribute(AccountInput::class);
        $command = new RemoveCustomRole(
            AccountActionSecurity::principal($request)->userId,
            RoleId::fromString(CatalogInput::id($request, 'roleId')),
            CatalogInput::roleRevision($input['expected_revision'])
        );

        $this->writes->dispatch($command, AccountInput::bearer($request));

        return $this->response->respond();
    }
}
