<?php

declare(strict_types=1);

namespace Tests\Unit\Adapter\Persistence;

use App\Adapter\Persistence\Account\AccountRow;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;

/**
 * Class AccountRowTest
 */
final class AccountRowTest extends TestCase
{
    /**
     * Preserves the exact SQLite timestamp across a timezone change and round trip
     */
    public function testTimestampRoundTripKeepsUtcAndMicroseconds(): void
    {
        $stamp = '2030-04-01T00:15:02.123456Z';
        $source = new DateTimeImmutable('2030-04-01T01:15:02.123456+01:00');
        $decoded = new AccountRow(['deadline' => $stamp])->time('deadline');

        self::assertSame($stamp, AccountRow::encodeTime($source));
        self::assertSame('2030-04-01 00:15:02.123456 +00:00', $decoded->format('Y-m-d H:i:s.u P'));
    }

    /**
     * Preserves the difference between an intentional null and an absent column
     */
    public function testExplicitNullIsAcceptedForAnOptionalDeadline(): void
    {
        self::assertNull(new AccountRow(['deadline' => null])->nullableTime('deadline'));
    }

    /**
     * Reads persisted text and integer authority without coercion
     */
    public function testReadsExactPersistedScalars(): void
    {
        $row = new AccountRow(['state' => 'active', 'revision' => 2]);

        self::assertSame('active', $row->text('state'));
        self::assertSame(2, $row->number('revision'));
    }

    /**
     * Refuses corrupt or incomplete persisted authority rather than manufacturing defaults
     *
     * @param 'text'|'number'|'time'|'nullableTime' $accessor
     * @param array<string, mixed>                   $row
     */
    #[DataProvider('invalidAuthority')]
    public function testRejectsInvalidPersistedAuthority(string $accessor, array $row): void
    {
        $this->expectException(UnexpectedValueException::class);

        new AccountRow($row)->$accessor('value');
    }

    /**
     * Supplies invalid representations of typed authority
     *
     * @return iterable<string, array{string, array<string, mixed>}>
     */
    public static function invalidAuthority(): iterable
    {
        yield 'absent optional column' => ['nullableTime', []];
        yield 'null in required text' => ['text', ['value' => null]];
        yield 'empty text' => ['text', ['value' => '']];
        yield 'numeric string for revision' => ['number', ['value' => '2']];
        yield 'null in required deadline' => ['time', ['value' => null]];
        yield 'timestamp without timezone' => ['time', ['value' => '2030-03-01T00:00:00.000000']];
        yield 'impossible calendar date' => ['time', ['value' => '2030-04-31T00:00:00.000000Z']];
    }
}
