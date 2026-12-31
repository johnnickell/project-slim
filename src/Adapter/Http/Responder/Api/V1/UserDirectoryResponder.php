<?php

declare(strict_types=1);

namespace App\Adapter\Http\Responder\Api\V1;

use App\Adapter\Http\Attribute\OpenApiOperation;
use App\Adapter\Http\Attribute\OpenApiResponse;
use Fight\AccessControl\Domain\AccessControl\Role\Query\RoleView;
use Fight\AccessControl\Domain\AccessControl\User\Query\UserView;
use Fight\Common\Domain\Repository\ResultSet;
use Psr\Http\Message\ResponseInterface;

/**
 * Class UserDirectoryResponder
 */
final readonly class UserDirectoryResponder
{
    private const array USER = [
        'type'                 => 'object',
        'required'             => ['user_id', 'email', 'state', 'roles', 'created_at', 'updated_at'],
        'additionalProperties' => false,
        'properties'           => [
            'user_id'    => OpenApiOperation::UUID,
            'email'      => ['type' => 'string', 'format' => 'email'],
            'state'      => ['type' => 'string', 'enum' => ['pending_activation', 'active', 'disabled', 'deleted']],
            'roles'      => ['type' => 'array', 'items' => [
                'type'                 => 'object',
                'required'             => ['name', 'managed'],
                'additionalProperties' => false,
                'properties'           => ['name' => OpenApiOperation::ROLE_NAME, 'managed' => ['type' => 'boolean']]
            ]],
            'created_at' => ['type' => 'string', 'format' => 'date-time'],
            'updated_at' => ['type' => 'string', 'format' => 'date-time']
        ]
    ];
    private const array FAILURES = [
        401 => 'Current Bearer authentication required. Includes WWW-Authenticate: Bearer.',
        403 => 'Grant absent or account transport or Origin refused.',
        500 => 'Internal server error.'
    ];

    /**
     * Constructs UserDirectoryResponder
     */
    public function __construct(private AccountResponder $response)
    {
    }

    /**
     * Returns only directory fields and bounded page metadata
     *
     * @param ResultSet<UserView>|UserView $view
     * @param array<string, RoleView>     $roles
     */
    #[OpenApiResponse('account_users_list', 200, [
        'type'                 => 'object',
        'required'             => ['page', 'per_page', 'total_pages', 'total_records', 'records'],
        'additionalProperties' => false,
        'properties'           => [
            'page'          => ['type' => 'integer', 'minimum' => 1, 'maximum' => 1000],
            'per_page'      => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100],
            'total_pages'   => ['type' => 'integer', 'minimum' => 1],
            'total_records' => ['type' => 'integer', 'minimum' => 0],
            'records'       => ['type' => 'array', 'items' => self::USER]
        ]
    ], self::FAILURES + [400 => 'Invalid, duplicated or unsupported list options.'])]
    #[OpenApiResponse('account_users_show', 200, self::USER, [
        400 => 'Invalid User identifier.',
        403 => 'Grant absent or account transport, Origin or query input refused.',
        404 => 'User not found.'
    ] + self::FAILURES)]
    public function respond(ResultSet|UserView $view, array $roles): ResponseInterface
    {
        if ($view instanceof UserView) {
            return $this->response->respond(self::record($view, $roles));
        }

        $records = [];
        foreach ($view as $user) {
            $records[] = self::record($user, $roles);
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
     * Maps the published directory record
     *
     * @phpstan-param array<string, RoleView> $roles
     *
     * @return array<string, mixed>
     */
    private static function record(UserView $user, array $roles): array
    {
        $labels = [];
        foreach ($user->getRoleIds() as $roleId) {
            $role = $roles[$roleId->toString()];
            $labels[] = ['name' => $role->getName()->toString(), 'managed' => $role->isManaged()];
        }

        return [
            'user_id'    => $user->getUserId()->toString(),
            'email'      => $user->getEmail()->canonical(),
            'state'      => $user->getState()->value,
            'roles'      => $labels,
            'created_at' => $user->getCreatedAt()->format(DATE_ATOM),
            'updated_at' => $user->getUpdatedAt()->format(DATE_ATOM)
        ];
    }
}
