<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Account\User\Query;

use App\Domain\Account\User\Query\ListDirectoryUsers;
use Fight\Common\Domain\Exception\DomainException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Class ListDirectoryUsersTest
 */
final class ListDirectoryUsersTest extends TestCase
{
    /**
     * Retains the requested page and ordering across the message boundary
     */
    public function testRoundTripRetainsPaging(): void
    {
        $payload = ['page' => 2, 'per_page' => 1, 'orderings' => ['ID' => 'DESC']];

        self::assertSame($payload, ListDirectoryUsers::fromArray($payload)->toArray());
    }

    /**
     * Rejects malformed paging instead of silently selecting a different page or sort
     *
     * @param array<string, mixed> $payload
     */
    #[DataProvider('malformedPaging')]
    public function testRejectsMalformedPaging(array $payload): void
    {
        $this->expectException(DomainException::class);

        ListDirectoryUsers::fromArray($payload);
    }

    /**
     * Supplies invalid bounds and unnamed sorting fields
     *
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function malformedPaging(): iterable
    {
        yield 'non-integer page' => [['page' => '2', 'per_page' => 1, 'orderings' => []]];
        yield 'unnamed order' => [['page' => 2, 'per_page' => 1, 'orderings' => ['DESC']]];
    }
}
