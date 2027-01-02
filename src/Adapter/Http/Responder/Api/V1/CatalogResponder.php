<?php

declare(strict_types=1);

namespace App\Adapter\Http\Responder\Api\V1;

use App\Adapter\Http\Attribute\OpenApiOperation;
use App\Adapter\Http\Attribute\OpenApiResponse;
use App\Adapter\Http\Responder\Api\V1\AccountResponder;
use App\Application\Account\RoleMembership;
use Fight\AccessControl\Domain\AccessControl\Permission\Query\PermissionView;
use Fight\AccessControl\Domain\AccessControl\Role\Query\RoleView;
use Fight\Common\Domain\Repository\ResultSet;
use Psr\Http\Message\ResponseInterface;

/**
 * Class CatalogResponder
 */
final readonly class CatalogResponder
{
    /**
     * Constructs CatalogResponder
     */
    public function __construct(private AccountResponder $response)
    {
    }

    /**
     * Returns a safe catalog result in the no-store browser envelope
     *
     * @phpstan-param ResultSet<RoleView>|ResultSet<PermissionView>|RoleView|PermissionView|RoleMembership $view
     */
    #[OpenApiResponse('account_role_rename', 200, [
        'type'                 => 'object',
        'required'             => ['role_id', 'name', 'managed', 'revision'],
        'properties'           => [
            'role_id'  => OpenApiOperation::UUID,
            'name'     => OpenApiOperation::ROLE_NAME,
            'managed'  => ['type' => 'boolean'],
            'revision' => OpenApiOperation::ROLE_REVISION
        ],
        'additionalProperties' => false
    ], OpenApiResponse::ROLE_WRITE_FAILURES + [
        404 => 'Role not found.',
        409 => 'Stale revision, managed Role, reserved or duplicate name, or write conflict.'
    ])]
    public function respond(ResultSet|RoleView|PermissionView|RoleMembership $view): ResponseInterface
    {
        if ($view instanceof RoleMembership) {
            return $this->response->respond([
                'role_id'     => $view->roleId()->toString(),
                'revision'    => $view->revision()->toString(),
                'permissions' => array_map(self::record(...), $view->permissions())
            ]);
        }

        if (!$view instanceof ResultSet) {
            return $this->response->respond(self::record($view));
        }

        $records = [];
        foreach ($view as $record) {
            $records[] = self::record($record);
        }

        return $this->response->respond([
            'page'          => $view->page(),
            'per_page'      => $view->perPage(),
            'total_pages'   => $view->totalPages(),
            'total_records' => $view->totalRecords(),
            'records'       => $records
        ]);
    }

    /**
     * Returns only the fields of the public browser contract
     *
     * @return array<string, string|bool>
     */
    private static function record(RoleView|PermissionView $view): array
    {
        return $view instanceof RoleView ? [
            'role_id'  => $view->getRoleId()->toString(),
            'name'     => $view->getName()->toString(),
            'managed'  => $view->isManaged(),
            'revision' => $view->getRevision()->toString()
        ] : [
            'permission_id' => $view->getPermissionId()->toString(),
            'name'          => $view->getName()->toString(),
            'tier'          => $view->getTier()->value,
            'managed'       => $view->isManaged()
        ];
    }
}
