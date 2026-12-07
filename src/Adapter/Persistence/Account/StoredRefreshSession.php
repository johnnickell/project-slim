<?php

declare(strict_types=1);

namespace App\Adapter\Persistence\Account;

use DateTimeImmutable;
use Fight\AccessControl\Domain\AccessControl\RefreshSession\RefreshSession;
use Fight\AccessControl\Domain\AccessControl\RefreshSession\RefreshSessionId;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use UnexpectedValueException;

/**
 * Class StoredRefreshSession
 *
 * Hydrates current AccessControl refresh-session state from Slim storage.
 */
final class StoredRefreshSession extends RefreshSession
{
    /**
     * Restores the session with its complete ordered digest history
     *
     * @param array<string, mixed> $row
     * @param array $history
     *
     * @phpstan-param list<string> $history
     */
    public static function hydrate(array $row, array $history): self
    {
        return new self(
            RefreshSessionId::fromString(self::text($row, 'id')),
            UserId::fromString(self::text($row, 'user_id')),
            self::text($row, 'digest'),
            $history,
            new DateTimeImmutable(self::text($row, 'created_at')),
            new DateTimeImmutable(self::text($row, 'last_activity_at')),
            $history === [] ? null : new DateTimeImmutable(self::text($row, 'last_activity_at')),
            new DateTimeImmutable(self::text($row, 'idle_expires_at')),
            new DateTimeImmutable(self::text($row, 'absolute_expires_at')),
            self::number($row, 'authentication_version'),
            self::number($row, 'remembered') === 1,
            self::number($row, 'revision'),
            self::number($row, 'revoked') === 1
        );
    }

    /**
     * Reads a required persisted string
     *
     * @param array<string, mixed> $row
     */
    private static function text(array $row, string $column): string
    {
        $value = $row[$column] ?? null;
        if (!is_string($value) || $value === '') {
            throw new UnexpectedValueException('Invalid persisted session text.');
        }

        return $value;
    }

    /**
     * Reads a persisted SQLite integer without coercing non-integer values
     *
     * @param array<string, mixed> $row
     */
    private static function number(array $row, string $column): int
    {
        $value = $row[$column] ?? null;
        if (!is_int($value)) {
            throw new UnexpectedValueException('Invalid persisted session integer.');
        }

        return $value;
    }
}
