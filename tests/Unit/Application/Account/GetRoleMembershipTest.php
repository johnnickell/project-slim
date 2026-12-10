<?php

declare(strict_types=1);

namespace Tests\Unit\Application\Account;

use App\Application\Account\GetRoleMembership;
use Fight\Common\Domain\Exception\DomainException;
use PHPUnit\Framework\TestCase;

/**
 * Class GetRoleMembershipTest
 */
final class GetRoleMembershipTest extends TestCase
{
    /**
     * Retains the requested Role identifier across the query boundary
     */
    public function testRoundTripRetainsTheRoleId(): void
    {
        $id = '07e382af-6057-4fb5-9016-fbddff21fc40';

        self::assertSame(['role_id' => $id], GetRoleMembership::fromArray(['role_id' => $id])->toArray());
    }

    /**
     * Rejects a query without a single typed Role identifier
     */
    public function testRejectsMissingRoleId(): void
    {
        $this->expectException(DomainException::class);

        GetRoleMembership::fromArray([]);
    }
}
