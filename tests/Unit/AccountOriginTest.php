<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Adapter\Persistence\Account\AccountSettings;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Class AccountOriginTest
 */
final class AccountOriginTest extends TestCase
{
    /**
     * Preserves the exact configured HTTPS origin including a non-default port
     */
    public function testPreservesExactOrigin(): void
    {
        self::assertSame('https://preview.example.test:8443', AccountSettings::httpsOrigin(
            'https://preview.example.test:8443'
        ));
    }

    /**
     * Rejects unsafe or noncanonical origins rather than normalizing them
     */
    #[DataProvider('invalidOrigins')]
    public function testRejectsInvalidOrigin(string $origin): void
    {
        $this->expectException(InvalidArgumentException::class);

        AccountSettings::httpsOrigin($origin);
    }

    /**
     * Lists invalid inputs for local origin configuration
     *
     * @return iterable<string, array{string}>
     */
    public static function invalidOrigins(): iterable
    {
        yield 'not HTTPS' => ['http://preview.example.test'];
        yield 'no host' => ['https:///'];
        yield 'not a bare origin' => ['https://preview.example.test/'];
        yield 'invalid hostname' => ['https://not_a_host.test'];
        yield 'not lowercase' => ['https://Preview.example.test'];
        yield 'explicit default port' => ['https://preview.example.test:443'];
        yield 'zero port' => ['https://preview.example.test:0'];
        yield 'noncanonical port' => ['https://preview.example.test:0444'];
    }
}
