<?php

declare(strict_types=1);

namespace Tests\Unit\Adapter\Persistence;

use App\Adapter\Persistence\Account\SqliteLoginThrottle;
use Closure;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Fight\AccessControl\Application\AccessControl\Timing\Service\Clock;
use Fight\Common\Domain\Value\Internet\EmailAddress;
use org\bovigo\vfs\vfsStream;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Class SqliteLoginThrottleTest
 */
final class SqliteLoginThrottleTest extends TestCase
{
    /**
     * Counts a private bucket after pruning expired entries and charges only admitted work
     */
    #[DataProvider('budgets')]
    public function testAdmissionChargesAvailableBudget(string $identity, int $count, bool $allowed): void
    {
        $clock = $this->createStub(Clock::class);
        $clock->method('now')->willReturn(new DateTimeImmutable('@2000'));
        $key = str_repeat('k', 32);
        $bucket = hash_hmac('sha256', $identity, $key);
        $db = $this->createMock(Connection::class);
        $db->method('transactional')->willReturnCallback(static fn (Closure $admit): mixed => $admit($db));
        $pruned = false;
        $db->method('executeStatement')->willReturnCallback(static function (string $sql, array $args = []) use (&$pruned): int {
            if (str_starts_with($sql, 'DELETE FROM attempt')) {
                self::assertSame([1100], $args);
                $pruned = true;
            }

            return 0;
        });
        $db->expects(self::once())->method('fetchOne')->with(self::stringContains('count(*)'), [$bucket])
            ->willReturnCallback(static function () use (&$pruned, $count): int {
                self::assertTrue($pruned);

                return $count;
            });
        $db->expects($allowed ? self::once() : self::never())->method('insert')->with('attempt', [
            'bucket' => $bucket, 'at' => 2000
        ]);
        $db->expects(self::once())->method('close');
        $root = vfsStream::setup('account', 0700, ['admission.sqlite' => 'virtual placeholder']);
        $throttle = SqliteLoginThrottle::forPreparedFile(
            $root->url().'/admission.sqlite',
            $key,
            $clock,
            static fn (): Connection => $db
        );

        $admitted = $identity === 'endpoint:sign-in'
            ? $throttle->allowsEndpoint('sign-in') : $throttle->allows(EmailAddress::fromString('Applicant@Example.test'));

        self::assertSame($allowed, $admitted);
    }

    /**
     * Supplies independently scoped limits at and below exhaustion
     *
     * @return iterable<string, array{string, int, bool}>
     */
    public static function budgets(): iterable
    {
        yield 'email has one attempt left' => ['email:applicant@example.test', 4, true];
        yield 'email budget exhausted' => ['email:applicant@example.test', 5, false];
        yield 'endpoint has one attempt left' => ['endpoint:sign-in', 299, true];
        yield 'endpoint budget exhausted' => ['endpoint:sign-in', 300, false];
    }

    /**
     * Does not create a database from a request if the setup step has not run
     */
    public function testMissingPreparedFileDoesNotOpenADriver(): void
    {
        $path = vfsStream::setup('account')->url().'/admission.sqlite';
        $clock = $this->createStub(Clock::class);
        $throttle = SqliteLoginThrottle::forPreparedFile(
            $path,
            str_repeat('k', 32),
            $clock,
            static fn (): never => self::fail('A request cannot open missing storage.')
        );
        $this->expectExceptionMessage('Account admission has not been prepared.');

        $throttle->allowsEndpoint('sign-in');
    }

    /**
     * Releases the setup connection even if schema preparation fails
     */
    public function testPreparationClosesConnectionOnIndexFailure(): void
    {
        $path = vfsStream::setup('account')->url().'/admission.sqlite';
        $connection = $this->createMock(Connection::class);
        $connection->method('executeStatement')->willReturnCallback(static function (string $sql): int {
            if (str_starts_with($sql, 'CREATE INDEX')) {
                throw new RuntimeException('Schema write refused.');
            }

            return 0;
        });
        $connection->expects(self::once())->method('close');
        $this->expectExceptionMessage('Schema write refused.');

        SqliteLoginThrottle::prepare($path, static fn (): Connection => $connection);
    }

    /**
     * Denies admission on invalid storage evidence and releases the connection
     */
    public function testInvalidCountCannotAdmitWork(): void
    {
        $clock = $this->createStub(Clock::class);
        $clock->method('now')->willReturn(new DateTimeImmutable('@2000'));
        $db = $this->createMock(Connection::class);
        $db->method('transactional')->willReturnCallback(static fn (Closure $admit): mixed => $admit($db));
        $db->method('fetchOne')->willReturn(false);
        $db->expects(self::never())->method('insert');
        $db->expects(self::once())->method('close');
        $throttle = new SqliteLoginThrottle(static fn (): Connection => $db, str_repeat('k', 32), $clock);
        $this->expectExceptionMessage('Account admission returned an invalid count.');
        $this->expectException(RuntimeException::class);

        $throttle->allowsEndpoint('sign-in');
    }
}
