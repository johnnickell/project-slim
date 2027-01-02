<?php

declare(strict_types=1);

namespace App\Application\Account;

use Fight\AccessControl\Domain\AccessControl\Role\RoleId;
use Fight\Common\Domain\Exception\DomainException;
use Fight\Common\Domain\Messaging\Query\Query;

/**
 * Class GetRoleMembership
 */
final readonly class GetRoleMembership implements Query
{
    /**
     * Constructs GetRoleMembership
     */
    public function __construct(private RoleId $roleId)
    {
    }

    /**
     * @inheritDoc
     */
    public static function fromArray(array $data): static
    {
        if (!is_string($data['role_id'] ?? null)) {
            throw new DomainException('Role membership requires a Role identifier.');
        }

        return new self(RoleId::fromString($data['role_id']));
    }

    /**
     * Returns the requested Role identifier
     */
    public function roleId(): RoleId
    {
        return $this->roleId;
    }

    /**
     * @inheritDoc
     */
    public function toArray(): array
    {
        return ['role_id' => $this->roleId->toString()];
    }
}
