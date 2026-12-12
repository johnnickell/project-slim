<?php

declare(strict_types=1);

namespace Tests\Unit\Adapter\Http\Catalog;

use App\Adapter\Http\Attribute\RequiresPermission;
use LogicException;

/**
 * Class MultipleRoleGrantsAction
 */
#[RequiresPermission('CREATE_ROLES')]
#[RequiresPermission('UPDATE_ROLES')]
final readonly class MultipleRoleGrantsAction
{
    /**
     * Rejects execution of this intentionally inadmissible fixture
     */
    public function handle(): never
    {
        throw new LogicException();
    }
}
