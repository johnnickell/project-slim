<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Account\User\Query;

use App\Domain\Account\User\Query\GetDirectoryUser;
use Fight\Common\Domain\Exception\DomainException;
use PHPUnit\Framework\TestCase;

/**
 * Class GetDirectoryUserTest
 */
final class GetDirectoryUserTest extends TestCase
{
    /**
     * Retains the requested User identifier across the message boundary
     */
    public function testRoundTripRetainsTheUserId(): void
    {
        $payload = ['user_id' => '07000000-0000-4000-8000-000000000001'];

        self::assertSame($payload, GetDirectoryUser::fromArray($payload)->toArray());
    }

    /**
     * Rejects a detail query without a User identifier
     */
    public function testRejectsMissingUserId(): void
    {
        $this->expectException(DomainException::class);

        GetDirectoryUser::fromArray([]);
    }
}
