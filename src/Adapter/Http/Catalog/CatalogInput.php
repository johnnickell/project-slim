<?php

declare(strict_types=1);

namespace App\Adapter\Http\Catalog;

use Fight\AccessControl\Domain\AccessControl\Role\Exception\RoleNameException;
use Fight\AccessControl\Domain\AccessControl\Role\Exception\RoleRevisionException;
use Fight\AccessControl\Domain\AccessControl\Role\RoleName;
use Fight\AccessControl\Domain\AccessControl\Role\RoleRevision;
use Fight\Common\Adapter\Http\Error\SafeHttpFailure;
use Fight\Common\Domain\Repository\Pagination;
use Psr\Http\Message\ServerRequestInterface;
use Slim\Routing\RouteContext;

/**
 * Class CatalogInput
 */
final readonly class CatalogInput
{
    public const array NAME_RULE = [
        'field' => 'name',
        'label' => 'Role name',
        'rules' => 'required|type[string]|min_length[6]|max_length[255]'
    ];
    public const array REVISION_RULE = [
        'field' => 'expected_revision',
        'label' => 'Expected Role revision',
        'rules' => 'required|type[string]|min_length[38]|max_length[46]'
    ];
    public const array CONFIRM_RULE = ['field' => 'confirm', 'label' => 'Confirmation', 'rules' => 'required|true'];

    /**
     * Validates canonical, bounded catalog paging and ordering fields
     */
    public static function pagination(ServerRequestInterface $request, bool $users = false): Pagination
    {
        $query = $request->getUri()->getQuery();
        $fields = [];
        foreach ($query === '' ? [] : explode('&', $query) as $field) {
            if (
                preg_match('/\A(page|per_page|sort|order)=([a-zA-Z0-9]{1,7})\z/', $field, $parts) !== 1
                || isset($fields[$parts[1]])
            ) {
                throw SafeHttpFailure::badRequest();
            }

            $fields[$parts[1]] = $parts[2];
        }

        $page = self::positive($fields['page'] ?? '1', 1000);
        $size = self::positive($fields['per_page'] ?? '25', 100);
        $sort = $fields['sort'] ?? ($users ? 'Created' : 'Name');
        $ordering = $users ? ['ID', 'Created'] : ['Name', 'ID', 'Created'];
        $order = $fields['order'] ?? 'asc';
        if (!in_array($sort, $ordering, true) || !in_array($order, ['asc', 'desc'], true)) {
            throw SafeHttpFailure::badRequest();
        }

        return Pagination::strict($page, $size, [$sort => strtoupper($order)]);
    }

    /**
     * Validates one canonical identifier from a matched route
     */
    public static function id(ServerRequestInterface $request, string $parameter): string
    {
        $id = RouteContext::fromRequest($request)->getRoute()?->getArgument($parameter) ?? '';
        if (preg_match('/\A[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}\z/', $id) !== 1) {
            throw SafeHttpFailure::badRequest();
        }

        return $id;
    }

    /**
     * Validates a name with the package contract without exposing rejected input
     */
    public static function roleName(string $name): RoleName
    {
        try {
            return RoleName::fromString($name);
        } catch (RoleNameException) {
            throw SafeHttpFailure::badRequest();
        }
    }

    /**
     * Validates the exact Role revision supplied by the caller
     */
    public static function roleRevision(string $revision): RoleRevision
    {
        try {
            return RoleRevision::fromString($revision);
        } catch (RoleRevisionException) {
            throw SafeHttpFailure::badRequest();
        }
    }

    /**
     * Validates a canonical positive decimal field before converting it
     */
    private static function positive(string $value, int $max): int
    {
        if (preg_match('/\A[1-9][0-9]{0,3}\z/', $value) !== 1 || (int) $value > $max) {
            throw SafeHttpFailure::badRequest();
        }

        return (int) $value;
    }
}
