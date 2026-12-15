<?php

declare(strict_types=1);

namespace App\Application\Account;

use DateTimeImmutable;
use Fight\AccessControl\Domain\AccessControl\Role\Role;
use Fight\AccessControl\Domain\AccessControl\Role\RoleName;
use Fight\AccessControl\Domain\AccessControl\User\User;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\AccessControl\Domain\AccessControl\User\UserState;

/**
 * Class DirectoryUser
 *
 * Carries the safe directory projection, including the assigned Role label
 */
final readonly class DirectoryUser
{
    /**
     * Constructs DirectoryUser
     */
    public function __construct(
        public UserId $userId,
        public string $canonicalEmail,
        public UserState $state,
        public RoleName $roleName,
        public bool $managedRole,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt
    ) {
    }

    /**
     * Projects only the User and assigned Role fields safe for the directory
     */
    public static function fromUserAndRole(User $user, Role $role): self
    {
        return new self(
            $user->getId(),
            $user->getEmail()->canonical(),
            $user->getState(),
            $role->getName(),
            $role->isManaged(),
            $user->getCreatedAt(),
            $user->getUpdatedAt()
        );
    }
}
