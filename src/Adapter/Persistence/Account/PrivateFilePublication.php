<?php

declare(strict_types=1);

namespace App\Adapter\Persistence\Account;

use Closure;
use SensitiveParameter;

/**
 * Class PrivateFilePublication
 *
 * Publishes a complete file without replacing another writer's file.
 */
final readonly class PrivateFilePublication
{
    /**
     * Constructs PrivateFilePublication
     *
     * @phpstan-param Closure(string, string): (string|false) $temporary
     * @phpstan-param Closure(string, string): bool           $link
     * @phpstan-param Closure(string): (string|false)         $canonicalDirectory
     */
    public function __construct(
        private Closure $temporary = tempnam(...),
        private Closure $link = link(...),
        private Closure $canonicalDirectory = realpath(...)
    ) {
    }

    /**
     * Writes in the prepared private directory, leaving conflict policy to the caller
     *
     * @phpstan-param Closure(string): bool $acceptExisting
     */
    public function publish(
        string $path,
        string $prefix,
        #[SensitiveParameter] string $contents,
        Closure $acceptExisting
    ): bool {
        $directory = dirname($path);
        $temporary = @($this->temporary)($directory, $prefix);
        if ($temporary === false) {
            return false;
        }

        try {
            // tempnam can fall back outside the requested directory. Never write private bytes there.
            if (dirname($temporary) !== ($this->canonicalDirectory)($directory)) {
                return false;
            }

            if (@file_put_contents($temporary, $contents) !== strlen($contents)) {
                return false;
            }

            return @($this->link)($temporary, $path) || $acceptExisting($path);
        } finally {
            unlink($temporary);
        }
    }
}
