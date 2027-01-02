<?php

declare(strict_types=1);

namespace Tests\Unit\Adapter\Persistence;

use App\Adapter\Persistence\Account\AccountSettings;
use App\Adapter\Persistence\Account\PrivateFilePublication;
use org\bovigo\vfs\vfsStream;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Class AccountSettingsTest
 */
final class AccountSettingsTest extends TestCase
{
    private const string ORIGIN = 'https://preview.example.test';

    /**
     * Rejects an explicit empty directory rather than using the root filesystem
     */
    public function testExplicitEmptyDirectoryIsInvalid(): void
    {
        $this->expectExceptionMessage('Set the private resource directory to an absolute path.');
        AccountSettings::privateDirectory('');
    }

    /**
     * Keeps an explicit absolute directory while removing trailing separators
     */
    public function testNormalizesAbsolutePrivateDirectory(): void
    {
        self::assertSame('/fixture/account', AccountSettings::privateDirectory('/fixture/account///'));
    }

    /**
     * Refuses before writing secrets if native temp allocation falls back outside the private directory
     */
    public function testTemporaryFallbackDoesNotReceiveKeys(): void
    {
        $root = vfsStream::setup('checkout');
        $account = vfsStream::newDirectory('account', 0700)->at($root)->url();
        $fallback = vfsStream::newFile('fallback', 0600)->at($root);
        $fallbackPath = $fallback->url();
        $publication = new PrivateFilePublication(
            static fn (): string => $fallbackPath,
            static fn (): bool => self::fail('Unexpected publication outside the private directory.'),
            static fn (): string => $account
        );

        try {
            AccountSettings::prepare($account, self::ORIGIN, $publication);
            self::fail('Settings must not be published from a temporary fallback directory.');
        } catch (RuntimeException $error) {
            self::assertSame('Cannot publish private account settings.', $error->getMessage());
        }

        self::assertSame('', $fallback->getContent());
        self::assertFalse(file_exists($fallbackPath));
        self::assertFalse(file_exists($account.'/settings.json'));
    }

    /**
     * Creates private storage and opens completed settings from the first writer
     */
    public function testPreparationAdoptsTheOtherWritersKeysWithoutReplacingThem(): void
    {
        $root = vfsStream::setup('checkout');
        $path = $root->url().'/account';
        $publication = new PrivateFilePublication(
            static function (string $directory): string {
                self::assertSame(0700, fileperms($directory) & 0777);
                $temporary = $directory.'/.staged';
                file_put_contents($temporary, '');
                chmod($temporary, 0600);

                return $temporary;
            },
            static function (string $temporary, string $target) use ($root, $path): bool {
                $proposed = json_decode(file_get_contents($temporary), true, 2, JSON_THROW_ON_ERROR);
                self::assertSame(self::ORIGIN, $proposed['origin']);
                self::assertNotSame($proposed['token_key'], $proposed['delivery_key']);
                vfsStream::newFile('settings.json', 0600)->withContent(self::settings())->at($root->getChild('account'));
                self::assertSame($path.'/settings.json', $target);

                return false;
            },
            static fn (): string => $path
        );

        $settings = AccountSettings::prepare($path, self::ORIGIN, $publication);

        self::assertSame(self::ORIGIN, $settings->origin());
        self::assertSame(str_repeat('a', 32), $settings->tokenKey());
        self::assertSame(str_repeat('b', 32), $settings->deliveryKey());
        self::assertSame(self::settings(), file_get_contents($path.'/settings.json'));
        self::assertFalse(file_exists($path.'/.staged'));
        $this->expectExceptionMessage('These account settings already have a different origin.');
        AccountSettings::prepare($path, 'https://other.example.test', $publication);
    }

    /**
     * Refuses settings from a directory that cannot be made private
     */
    #[DataProvider('invalidDirectories')]
    public function testPreparationRejectsUnsafeDirectories(int $permissions, string $name, string $message): void
    {
        $root = vfsStream::setup('checkout', $permissions);
        $this->expectExceptionMessage($message);

        @AccountSettings::prepare($root->url().$name, self::ORIGIN);
    }

    /**
     * Supplies paths for missing write access or inappropriate public permissions
     *
     * @return iterable<string, array{int, string, string}>
     */
    public static function invalidDirectories(): iterable
    {
        yield 'cannot create child' => [0500, '/account', 'Cannot create the private account directory.'];
        yield 'existing public directory' => [0755, '', 'The account directory must be private.'];
    }

    /**
     * Rejects settings before use unless their shape, keys and permissions are valid
     */
    #[DataProvider('invalidSettings')]
    public function testOpeningInvalidSettingsFails(string|null $content, int $permissions, string $message): void
    {
        $root = vfsStream::setup('account', 0700);
        if ($content !== null) {
            vfsStream::newFile('settings.json', $permissions)->withContent($content)->at($root);
        }

        $this->expectExceptionMessage($message);
        AccountSettings::open($root->url());
    }

    /**
     * Supplies missing or unsafe persisted settings
     *
     * @return iterable<string, array{string|null, int, string}>
     */
    public static function invalidSettings(): iterable
    {
        yield 'missing' => [null, 0600, 'Private account settings have not been prepared.'];
        yield 'public' => [self::settings(), 0644, 'Private account settings have not been prepared.'];
        yield 'non-object' => ['false', 0600, 'Invalid private account settings.'];
        yield 'noncanonical key' => [self::settings('not-hex'), 0600, 'Invalid private account key.'];
        yield 'missing key' => ['{"origin":"'.self::ORIGIN.'"}', 0600, 'Invalid private account key.'];
    }

    /**
     * Provides fixed dummy keys, never settings from a real checkout
     */
    private static function settings(string $token = ''): string
    {
        return json_encode([
            'origin' => self::ORIGIN,
            'token_key' => $token === '' ? str_repeat('61', 32) : $token,
            'delivery_key' => str_repeat('62', 32)
        ], JSON_THROW_ON_ERROR);
    }
}
