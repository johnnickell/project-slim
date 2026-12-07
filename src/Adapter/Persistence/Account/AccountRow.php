<?php

declare(strict_types=1);

namespace App\Adapter\Persistence\Account;

use DateTimeImmutable;
use DateTimeZone;
use UnexpectedValueException;

/**
 * Class AccountRow
 *
 * Reads exact PostgreSQL values without silently coercing invalid persisted authority.
 */
final readonly class AccountRow
{
    /**
     * Constructs AccountRow
     *
     * @param array<string, mixed> $row
     */
    public function __construct(private array $row)
    {
    }

    /**
     * Formats a timestamp in sortable UTC without losing fractional seconds
     */
    public static function encodeTime(?DateTimeImmutable $value): ?string
    {
        return $value?->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.u\Z');
    }

    /**
     * Reads a required text value
     */
    public function text(string $column): string
    {
        return $this->nullableText($column) ?? throw new UnexpectedValueException('Missing persisted account text.');
    }

    /**
     * Reads nullable text without converting a missing column to a null value
     */
    public function nullableText(string $column): ?string
    {
        $value = $this->value($column);
        if ($value !== null && (!is_string($value) || $value === '')) {
            throw new UnexpectedValueException('Invalid persisted account text.');
        }

        return $value;
    }

    /**
     * Reads an exact integer value
     */
    public function number(string $column): int
    {
        $value = $this->value($column);
        if (!is_int($value)) {
            throw new UnexpectedValueException('Invalid persisted account integer.');
        }

        return $value;
    }

    /**
     * Reads a timestamp with unambiguous offset and full precision
     */
    public function time(string $column): DateTimeImmutable
    {
        return $this->nullableTime($column) ?? throw new UnexpectedValueException('Missing persisted timestamp.');
    }

    /**
     * Reads an optional timestamp without relying on PHP defaults
     */
    public function nullableTime(string $column): ?DateTimeImmutable
    {
        $text = $this->nullableText($column);
        if ($text === null) {
            return null;
        }

        $time = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:s.u\Z', $text, new DateTimeZone('UTC'));
        if ($time === false || self::encodeTime($time) !== $text) {
            throw new UnexpectedValueException('Invalid persisted account timestamp.');
        }

        return $time;
    }

    /**
     * Retrieves a present column even when its value is null
     */
    private function value(string $column): mixed
    {
        if (!array_key_exists($column, $this->row)) {
            throw new UnexpectedValueException('Missing persisted account column.');
        }

        return $this->row[$column];
    }
}
