<?php

declare(strict_types=1);

namespace App\Adapter\Persistence\Account;

use Fight\AccessControl\Domain\AccessControl\Role\RoleId;
use Fight\AccessControl\Domain\AccessControl\User\PasswordHash;
use Fight\AccessControl\Domain\AccessControl\User\User;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\AccessControl\Domain\AccessControl\User\UserState;
use Fight\Common\Domain\Value\Internet\EmailAddress;

/**
 * Class StoredUser
 */
final class StoredUser extends User
{
    /**
     * Restores the complete User authority supported by first-admin storage
     *
     * @param array<string, mixed> $record
     */
    public static function hydrate(array $record): User
    {
        $row = new AccountRow($record);
        $hash = $row->nullableText('password_hash');

        return new self(
            UserId::fromString($row->text('id')),
            EmailAddress::fromString($row->text('email')),
            UserState::from($row->text('state')),
            $row->time('created_at'),
            $row->time('updated_at'),
            $hash === null ? null : PasswordHash::fromString($hash),
            $row->number('authentication_version'),
            $row->number('authentication_revision'),
            [RoleId::fromString($row->text('role_id'))],
            $row->number('assignment_revision'),
            null,
            0,
            $row->number('canonical_email_revision')
        );
    }
}
