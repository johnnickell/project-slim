<?php

declare(strict_types=1);

namespace Tests\Unit\Adapter\Persistence;

use App\Adapter\Persistence\Account\AccountDatabase;
use App\Adapter\Persistence\Account\LegacySqliteImport;
use Closure;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Statement;
use PDO;
use PDOStatement;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class LegacySqliteImportTest extends TestCase
{
    public function testRefusesARelativePathBeforePreparingTheDestination(): void
    {
        $database = new AccountDatabase(
            static fn (): never => self::fail('A relative path must not reach the destination.'),
            static fn (): never => self::fail('A relative path must not start setup.')
        );
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Supply absolute paths to regular SQLite snapshots.');

        LegacySqliteImport::run($database, 'relative.sqlite', '/old/admission');
    }

    #[DataProvider('unreadableVersions')]
    public function testRefusesAnUnusableAccountVersionBeforePreparingTheDestination(int|false $version): void
    {
        $source = $this->createStub(PDO::class);
        $source->method('query')->with('PRAGMA user_version')->willReturn($this->versionResult($version));
        $database = new AccountDatabase(
            static fn (): never => self::fail('An unusable snapshot must not reach the destination.'),
            static fn (): never => self::fail('An unusable snapshot must not start setup.')
        );
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Import requires a version 3 SQLite account snapshot.');

        LegacySqliteImport::run($database, '/old/account', '/old/admission', static fn (): PDO => $source);
    }

    /** @return iterable<string, array{int|false}> */
    public static function unreadableVersions(): iterable
    {
        yield 'legacy version not supported' => [2];
        yield 'version cannot be read' => [false];
    }

    public function testPreservesNullableAndTypedAccountValuesWhenCopying(): void
    {
        $empty = $this->createStub(PDOStatement::class);
        $empty->method('fetch')->willReturn(false);
        $users = $this->createStub(PDOStatement::class);
        $users->method('fetch')->willReturn([
            'fixture-user', 'user@example.test', 'user@example.test', 'ACTIVE',
            '2030-01-01', '2030-01-01', null, 2, 3, 4, 5, null
        ], false);
        $version = $this->versionResult(3);
        $account = $this->createStub(PDO::class);
        $account->method('query')->willReturnCallback(static fn (string $sql): PDOStatement|false => match (true) {
            $sql === 'PRAGMA user_version' => $version,
            str_ends_with($sql, ' FROM account_user') => $users,
            default => $empty
        });
        $admission = $this->createStub(PDO::class);
        $admission->method('query')->willReturn($empty);

        $target = $this->createStub(Connection::class);
        $otherInsert = $this->createStub(Statement::class);
        $userInsert = $this->createMock(Statement::class);
        $values = [];
        $userInsert->method('bindValue')->willReturnCallback(
            static function (int $position, mixed $value, ParameterType $type) use (&$values): void {
                $values[$position] = [$value, $type];
            }
        );
        $userInsert->expects(self::once())->method('executeStatement');
        $target->method('prepare')->willReturnCallback(static fn (string $sql): Statement =>
            str_starts_with($sql, 'INSERT INTO account_user (') ? $userInsert : $otherInsert);

        LegacySqliteImport::run(
            $this->newStore($target),
            '/old/account',
            '/old/admission',
            static fn (string $path): PDO => $path === '/old/account' ? $account : $admission
        );

        self::assertSame(['fixture-user', ParameterType::STRING], $values[1]);
        self::assertSame([null, ParameterType::NULL], $values[7]);
        self::assertSame([2, ParameterType::INTEGER], $values[8]);
    }

    public function testAnUnreadableAdmissionTablePreventsPublishingReadiness(): void
    {
        $empty = $this->createStub(PDOStatement::class);
        $empty->method('fetch')->willReturn(false);
        $version = $this->versionResult(3);
        $account = $this->createStub(PDO::class);
        $account->method('query')->willReturnCallback(static fn (string $sql): PDOStatement|false =>
            $sql === 'PRAGMA user_version' ? $version : $empty);
        $admission = $this->createStub(PDO::class);
        $admission->method('query')->willReturn(false);
        $target = $this->createMock(Connection::class);
        $target->method('prepare')->willReturn($this->createStub(Statement::class));
        $target->expects(self::never())->method('insert');
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('PostgreSQL account setup failed.');

        LegacySqliteImport::run(
            $this->newStore($target),
            '/old/account',
            '/old/admission',
            static fn (string $path): PDO => $path === '/old/account' ? $account : $admission
        );
    }

    private function versionResult(int|false $version): PDOStatement|false
    {
        if ($version === false) {
            return false;
        }

        $result = $this->createStub(PDOStatement::class);
        $result->method('fetchColumn')->willReturn($version);

        return $result;
    }

    private function newStore(Connection $target): AccountDatabase
    {
        $native = $this->createStub(PDO::class);
        $native->method('exec')->willReturn(0);
        $target->method('getNativeConnection')->willReturn($native);
        $target->method('fetchOne')->willReturn(null);
        $target->method('transactional')->willReturnCallback(static fn (Closure $operation) => $operation($target));

        return new AccountDatabase(static fn (): Connection => $target, static fn (): string => 'fixture DDL');
    }
}
