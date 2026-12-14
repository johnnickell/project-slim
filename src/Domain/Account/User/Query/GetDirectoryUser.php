<?php

declare(strict_types=1);

namespace App\Domain\Account\User\Query;

use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\Common\Domain\Exception\DomainException;
use Fight\Common\Domain\Messaging\Query\Query;

/**
 * Class GetDirectoryUser
 *
 * Requests one DirectoryUser with its current Role display label
 */
final readonly class GetDirectoryUser implements Query
{
    /**
     * Constructs GetDirectoryUser
     */
    public function __construct(public UserId $userId)
    {
    }

    /**
     * @inheritDoc
     */
    public static function fromArray(array $data): static
    {
        if (!is_string($data['user_id'] ?? null)) {
            throw new DomainException('A directory lookup requires a User identifier.');
        }

        return new self(UserId::fromString($data['user_id']));
    }

    /**
     * @inheritDoc
     */
    public function toArray(): array
    {
        return ['user_id' => $this->userId->toString()];
    }
}
