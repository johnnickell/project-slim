<?php

declare(strict_types=1);

namespace Tests\Unit\Adapter\Persistence;

use App\Adapter\Persistence\Account\AccountDatabase;
use App\Adapter\Persistence\Account\LegacySqliteImport;
use PDO;
use PDOStatement;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Class LegacySqliteImportTest
 */
final class LegacySqliteImportTest extends TestCase
{
    /**
     * Refuses a relative snapshot path before opening PostgreSQL
     */
    public function testRefusesARelativePathBeforePreparingTheDestination(): void
    {
        $database = new AccountDatabase(static fn (): never => self::fail('A relative path must not open the store.'));
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Supply absolute paths to regular SQLite snapshots.');

        LegacySqliteImport::run($database, 'relative.sqlite', '/old/admission');
    }

    /**
     * Refuses an unrecognized account snapshot before opening PostgreSQL
     */
    #[DataProvider('unreadableVersions')]
    public function testRefusesAnUnusableAccountVersionBeforePreparingTheDestination(int|false $version): void
    {
        $source = $this->createStub(PDO::class);
        $source->method('query')->with('PRAGMA user_version')->willReturn($this->versionResult($version));
        $database = new AccountDatabase(
            static fn (): never => self::fail('An unusable snapshot must not open the store.')
        );
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Import requires a version 3 SQLite account snapshot.');

        LegacySqliteImport::run($database, '/old/account', '/old/admission', static fn (): PDO => $source);
    }

    /**
     * Lists unsupported snapshot markers
     *
     * @return iterable<string, array{int|false}>
     */
    public static function unreadableVersions(): iterable
    {
        yield 'legacy version not supported' => [2];
        yield 'version cannot be read' => [false];
    }

    /**
     * Supplies the SQLite version result
     */
    private function versionResult(int|false $version): PDOStatement|false
    {
        if ($version === false) {
            return false;
        }

        $result = $this->createStub(PDOStatement::class);
        $result->method('fetchColumn')->willReturn($version);

        return $result;
    }
}
