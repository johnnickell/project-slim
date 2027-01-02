<?php

declare(strict_types=1);

namespace App\Adapter\Persistence\Account;

use InvalidArgumentException;
use RuntimeException;
use SensitiveParameter;

/**
 * Class AccountSettings
 *
 * Loads private settings for one explicitly prepared runtime.
 */
final readonly class AccountSettings
{
    /**
     * Constructs AccountSettings
     */
    private function __construct(
        private string $origin,
        #[SensitiveParameter] private string $tokenKey,
        #[SensitiveParameter] private string $deliveryKey
    ) {
    }

    /**
     * Requires an explicit absolute directory for private resources
     */
    public static function privateDirectory(#[SensitiveParameter] string $path): string
    {
        if (!str_starts_with($path, '/') || rtrim($path, '/') === '' || str_contains($path, "\0")) {
            throw new InvalidArgumentException('Set the private resource directory to an absolute path.');
        }

        return rtrim($path, '/');
    }

    /**
     * Opens the private configuration without falling back to shared keys
     */
    public static function open(string $directory): self
    {
        $path = $directory.'/settings.json';
        $mode = is_file($path) ? fileperms($path) : false;
        if ($mode === false || ($mode & 0077) !== 0) {
            throw new RuntimeException('Private account settings have not been prepared.');
        }

        $stored = file_get_contents($path);
        $data = is_string($stored) ? json_decode($stored, true, 2, JSON_THROW_ON_ERROR) : null;
        if (!is_array($data) || !is_string($data['origin'] ?? null)) {
            throw new RuntimeException('Invalid private account settings.');
        }

        return new self(
            self::httpsOrigin($data['origin']),
            self::decodeKey($data['token_key'] ?? null),
            self::decodeKey($data['delivery_key'] ?? null)
        );
    }

    /**
     * Creates checkout-owned settings once without replacing existing secrets
     */
    public static function prepare(
        string $directory,
        string $origin,
        PrivateFilePublication $publication = new PrivateFilePublication()
    ): self {
        $origin = self::httpsOrigin($origin);
        if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
            throw new RuntimeException('Cannot create the private account directory.');
        }

        $mode = fileperms($directory);
        if ($mode === false || ($mode & 0077) !== 0) {
            throw new RuntimeException('The account directory must be private.');
        }

        $path = $directory.'/settings.json';
        if (!is_file($path)) {
            $settings = json_encode([
                'origin'       => $origin,
                'token_key'    => bin2hex(random_bytes(32)),
                'delivery_key' => bin2hex(random_bytes(32))
            ], JSON_THROW_ON_ERROR);
            if (!$publication->publish($path, '.settings-', $settings, is_file(...))) {
                throw new RuntimeException('Cannot publish private account settings.');
            }
        }

        $settings = self::open($directory);
        if ($settings->origin !== $origin) {
            throw new RuntimeException('These account settings already have a different origin.');
        }

        return $settings;
    }

    /**
     * Validates an exact HTTPS origin, without any credentials, path or fragment
     */
    public static function httpsOrigin(string $value): string
    {
        $parts = parse_url($value);
        if (
            $parts === false || ($parts['scheme'] ?? null) !== 'https'
            || !isset($parts['host'])
            || array_diff_key($parts, ['scheme' => true, 'host' => true, 'port' => true]) !== []
            || filter_var($parts['host'], FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) === false
            || strtolower($value) !== $value || ($parts['port'] ?? null) === 443 || ($parts['port'] ?? null) === 0
            || $value !== 'https://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '')
        ) {
            throw new InvalidArgumentException('Specify the exact lowercase HTTPS origin without a trailing slash.');
        }

        return $value;
    }

    /**
     * Returns the prepared HTTPS origin
     */
    public function origin(): string
    {
        return $this->origin;
    }

    /**
     * Returns the binary token key
     */
    public function tokenKey(): string
    {
        return $this->tokenKey;
    }

    /**
     * Returns the binary delivery key
     */
    public function deliveryKey(): string
    {
        return $this->deliveryKey;
    }

    /**
     * Validates and decodes one stored independent binary key
     */
    private static function decodeKey(#[SensitiveParameter] mixed $value): string
    {
        if (!is_string($value) || preg_match('/\A[0-9a-f]{64}\z/', $value) !== 1) {
            throw new RuntimeException('Invalid private account key.');
        }

        return sodium_hex2bin($value);
    }
}
