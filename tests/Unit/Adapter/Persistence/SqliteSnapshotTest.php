<?php

declare(strict_types=1);

namespace Tests\Unit\Adapter\Persistence;

use App\Adapter\Persistence\Account\SqliteSnapshot;
use PDO;
use Pdo\Sqlite;
use PDOException;
use PDOStatement;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Class SqliteSnapshotTest
 */
final class SqliteSnapshotTest extends TestCase
{
    private const string PATH = '/old/account.sqlite';

    /**
     * Rejects unsafe sources before opening a database
     */
    #[DataProvider('unsafePaths')]
    public function testRefusesAnUnsafePathBeforeOpeningSqlite(
        bool $regular,
        ?string $link,
        ?string $existingSidecar,
        string $message
    ): void {
        $reader = new SqliteSnapshot(
            isFile: static fn (string $path): bool => $regular && $path === self::PATH,
            isLink: static fn (string $path): bool => $path === $link,
            fileExists: static fn (string $path): bool => $path === $existingSidecar,
            connect: static fn (): never => self::fail('An unsafe snapshot must not be opened.')
        );
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage($message);

        $reader->open(self::PATH);
    }

    /**
     * Supplies path and sidecar failures, including links without a live target
     *
     * @return iterable<string, array{bool, ?string, ?string, string}>
     */
    public static function unsafePaths(): iterable
    {
        $invalid = 'Supply absolute paths to regular SQLite snapshots.';
        $notStandalone = 'Close legacy writers and create standalone SQLite snapshots.';
        yield 'not a regular file' => [false, null, null, $invalid];
        yield 'link to a regular file' => [true, self::PATH, null, $invalid];
        yield 'write-ahead log' => [true, null, self::PATH.'-wal', $notStandalone];
        yield 'shared-memory sidecar' => [true, null, self::PATH.'-shm', $notStandalone];
        yield 'rollback journal' => [true, null, self::PATH.'-journal', $notStandalone];
        yield 'dangling sidecar link' => [true, self::PATH.'-journal', null, $notStandalone];
    }

    /**
     * Returns the validated connection using the read-only open flags
     */
    public function testReturnsTheReadOnlyConnectionForAnIntactSnapshot(): void
    {
        $integrity = $this->createMock(PDOStatement::class);
        $integrity->expects(self::once())->method('fetchAll')->with(PDO::FETCH_COLUMN)->willReturn(['ok']);
        $source = $this->createMock(PDO::class);
        $source->expects(self::once())->method('query')->with('PRAGMA quick_check')->willReturn($integrity);
        $reader = new SqliteSnapshot(
            isFile: static fn (string $path): bool => $path === self::PATH,
            isLink: static fn (): bool => false,
            fileExists: static fn (): bool => false,
            connect: static function (string $dsn, null $username, null $password, array $options) use ($source): PDO {
                self::assertSame('sqlite:'.self::PATH, $dsn);
                self::assertSame([Sqlite::ATTR_OPEN_FLAGS => Sqlite::OPEN_READONLY], $options);

                return $source;
            }
        );

        self::assertSame($source, $reader->open(self::PATH));
    }

    /**
     * Rejects anything other than SQLite's single success row
     *
     * @param list<string>|false $result
     */
    #[DataProvider('failedIntegrityResults')]
    public function testDoesNotReturnAConnectionWithoutAnUnqualifiedIntegrityPass(array|false $result): void
    {
        $report = false;
        if ($result !== false) {
            $report = $this->createStub(PDOStatement::class);
            $report->method('fetchAll')->willReturn($result);
        }
        $source = $this->createStub(PDO::class);
        $source->method('query')->willReturn($report);
        $reader = new SqliteSnapshot(
            isFile: static fn (): bool => true,
            isLink: static fn (): bool => false,
            fileExists: static fn (): bool => false,
            connect: static fn (): PDO => $source
        );
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('SQLite snapshot integrity check failed.');

        $reader->open(self::PATH);
    }

    /**
     * Supplies unavailable or invalid integrity results
     *
     * @return iterable<string, array{list<string>|false}>
     */
    public static function failedIntegrityResults(): iterable
    {
        yield 'unreadable report' => [false];
        yield 'empty report' => [[]];
        yield 'damage reported' => [['page not found']];
        yield 'unexpected extra row' => [['ok', 'page not found']];
    }

    /**
     * Lets SQLite open failures reach the caller without returning a connection
     */
    public function testPropagatesAnOpenFailureWithoutReturningAConnection(): void
    {
        $failure = new PDOException('SQLite refused the snapshot.');
        $reader = new SqliteSnapshot(
            isFile: static fn (): bool => true,
            isLink: static fn (): bool => false,
            fileExists: static fn (): bool => false,
            connect: static fn (): never => throw $failure
        );
        $this->expectExceptionObject($failure);

        $reader->open(self::PATH);
    }
}
