<?php

declare(strict_types=1);

namespace App\Adapter\Http\Account;

use App\Adapter\Http\Attribute\RequiresPermission;
use LogicException;
use ReflectionClass;
use Throwable;

/**
 * Class ActionAccess
 *
 * Inspects a matched protected account Action without constructing it
 */
final readonly class ActionAccess
{
    private const array PERMISSIONS = [
        'READ_OWN_SESSIONS', 'DELETE_OWN_SESSIONS', 'READ_ROLES', 'READ_PERMISSIONS', 'READ_USERS',
        'CREATE_ROLES', 'UPDATE_ROLES', 'DELETE_ROLES', 'MANAGE_ROLE_PERMISSIONS', 'INVITE_USERS'
    ];

    /**
     * Requires valid class-level permission declarations on the executed Action
     *
     * @return non-empty-list<string>
     */
    public static function inspect(mixed $callable): array
    {
        try {
            if (!is_string($callable) || !str_ends_with($callable, ':handle')) {
                throw new LogicException();
            }
            $actionName = substr($callable, 0, -strlen(':handle'));
            if (!class_exists($actionName)) {
                throw new LogicException();
            }
            $actionClass = new ReflectionClass($actionName);
            $method = $actionClass->getMethod('handle');
            $declarations = $actionClass->getAttributes(RequiresPermission::class);
            if (
                !$actionClass->isFinal() || !$method->isPublic() || $method->isStatic()
                || $method->getAttributes(RequiresPermission::class) !== [] || $declarations === []
            ) {
                throw new LogicException();
            }

            $permissions = [];
            foreach ($declarations as $declaration) {
                $permission = $declaration->newInstance()->name();
                if (!in_array($permission, self::PERMISSIONS, true)) {
                    throw new LogicException();
                }
                $permissions[] = $permission;
            }

            return $permissions;
        } catch (Throwable) {
            throw new LogicException('Invalid protected account Action access declaration.');
        }
    }
}
