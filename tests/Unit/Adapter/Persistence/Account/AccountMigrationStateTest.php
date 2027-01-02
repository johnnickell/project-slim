<?php

declare(strict_types=1);

namespace Tests\Unit\Adapter\Persistence\Account;

use App\Adapter\Persistence\Account\AccountMigrationState;
use App\Adapter\Persistence\Account\Exception\AccountMigrationException;
use App\Adapter\Persistence\Migration\Version00001;
use App\Adapter\Persistence\Migration\Version00002;
use App\Adapter\Persistence\Migration\Version00003;
use App\Adapter\Persistence\Migration\Version00004;
use App\Adapter\Persistence\Migration\Version00005;
use App\Adapter\Persistence\Migration\Version00006;
use App\Adapter\Persistence\Migration\Version00007;
use App\Adapter\Persistence\Migration\Version00008;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Class AccountMigrationStateTest
 */
final class AccountMigrationStateTest extends TestCase
{
    /**
     * Identifies empty storage before reading a marker
     */
    public function testRecognizesEmptyStorage(): void
    {
        self::assertSame(0, AccountMigrationState::checkedVersion([], null, []));
    }

    /**
     * Identifies one supported marker backed by matching structure
     */
    public function testAcceptsAKnownMarkerAndStructure(): void
    {
        $structure = ['tables' => 'known tables'];

        self::assertSame(2, AccountMigrationState::checkedVersion($structure, [2], [2 => $structure]));
    }

    /**
     * Rejects missing, malformed or unsupported markers on nonempty storage
     *
     * @param list<mixed>|null $markers
     */
    #[DataProvider('invalidMarkers')]
    public function testRejectsAnInvalidMarker(?array $markers, string $message): void
    {
        $structure = ['tables' => 'known tables'];
        $this->expectException(AccountMigrationException::class);
        $this->expectExceptionMessage($message);

        AccountMigrationState::checkedVersion($structure, $markers, [2 => $structure]);
    }

    /**
     * Lists unsupported marker reads and their refusal messages
     *
     * @return iterable<string, array{list<mixed>|null, string}>
     */
    public static function invalidMarkers(): iterable
    {
        yield 'no marker table' => [null, 'Target is not empty and has no account schema marker.'];
        $unsupported = 'Unsupported PostgreSQL account schema marker.';
        yield 'no row' => [[], $unsupported];
        yield 'duplicate rows' => [[2, 2], $unsupported];
        yield 'noninteger' => [['2'], $unsupported];
        yield 'unknown version' => [[3], $unsupported];
    }

    /**
     * Reports changed, extra and missing fingerprint categories without exposing their contents
     */
    public function testRefusesDriftWithOnlyCategoryNames(): void
    {
        $expected = ['columns' => 'original', 'constraints' => 'original', 'indexes' => 'original'];
        $actual = ['columns' => 'original', 'constraints' => 'changed', 'triggers' => 'extra'];
        $this->expectException(AccountMigrationException::class);
        $this->expectExceptionMessageMatches(
            '/\AUnexpected PostgreSQL schema drift: constraints, triggers, indexes\.\z/'
        );

        AccountMigrationState::checkedVersion($actual, [2], [2 => $expected]);
    }

    /**
     * Distinguishes fresh, pending and current stores
     *
     * @phpstan-param list<mixed>|null $history
     */
    #[DataProvider('acceptedStates')]
    public function testIdentifiesWhetherMigrationsAreNeeded(
        int $version,
        ?array $history,
        bool $baseline,
        bool $import,
        bool $pending
    ): void {
        self::assertSame($pending, AccountMigrationState::needsMigration($version, $history, $baseline, $import));
    }

    /**
     * Lists valid marker, history and operator mode combinations
     *
     * @return iterable<string, array{int, list<mixed>|null, bool, bool, bool}>
     */
    public static function acceptedStates(): iterable
    {
        yield 'fresh' => [0, null, false, false, true];
        yield 'fresh import' => [0, null, false, true, true];
        yield 'adopt known' => [2, null, true, false, true];
        yield 'continue tracked' => [2, [Version00001::class, Version00002::class], false, false, true];
        yield 'already current' => [8, [
            Version00001::class, Version00002::class, Version00003::class,
            Version00004::class, Version00005::class, Version00006::class, Version00007::class, Version00008::class
        ], false, false, false];
    }

    /**
     * Refuses inconsistent history or a mode that would bypass explicit preparation
     *
     * @phpstan-param list<mixed>|null $history
     */
    #[DataProvider('refusedStates')]
    public function testRefusesAnInvalidMigrationState(
        int $version,
        ?array $history,
        bool $baseline,
        bool $import,
        string $message
    ): void {
        $this->expectException(AccountMigrationException::class);
        $this->expectExceptionMessage($message);

        AccountMigrationState::needsMigration($version, $history, $baseline, $import);
    }

    /**
     * Lists inconsistent histories and inapplicable operator modes
     *
     * @return iterable<string, array{int, list<mixed>|null, bool, bool, string}>
     */
    public static function refusedStates(): iterable
    {
        $historyMismatch = 'Doctrine history does not match the verified account schema.';
        yield 'history alone' => [0, [], false, false, $historyMismatch];
        yield 'incomplete prefix' => [2, [Version00001::class], false, false, $historyMismatch];
        yield 'wrong prefix order' => [2, [Version00002::class, Version00001::class], false, false, $historyMismatch];
        $requiresBaseline = 'Baseline requires a known schema without Doctrine history.';
        yield 'baseline empty' => [0, null, true, false, $requiresBaseline];
        yield 'baseline tracked' => [1, [Version00001::class], true, false, $requiresBaseline];
        yield 'nonempty import' => [1, null, false, true, 'SQLite import requires an empty PostgreSQL destination.'];
        yield 'prepare without baseline' => [1, null, false, false, 'No Doctrine history. Rerun with --baseline.'];
    }
}
