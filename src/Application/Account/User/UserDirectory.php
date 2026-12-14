<?php

declare(strict_types=1);

namespace App\Application\Account\User;

use App\Application\Account\DirectoryUser;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\Common\Domain\Repository\Pagination;
use Fight\Common\Domain\Repository\ResultSet;

/**
 * Interface UserDirectory
 *
 * Reads safe User directory views without exposing credentials or sessions
 */
interface UserDirectory
{
    /**
     * Finds a directory User or returns null when absent
     */
    public function find(UserId $userId): ?DirectoryUser;

    /**
     * Reads the ordered page and total in one snapshot, even for an empty page
     *
     * @return ResultSet<DirectoryUser>
     */
    public function page(Pagination $pagination): ResultSet;
}
