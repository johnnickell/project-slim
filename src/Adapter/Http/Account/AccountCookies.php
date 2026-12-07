<?php

declare(strict_types=1);

namespace App\Adapter\Http\Account;

use Fight\Common\Adapter\Http\Error\SafeHttpFailure;
use Psr\Http\Message\ServerRequestInterface;
use SensitiveParameter;

/**
 * Class AccountCookies
 */
final class AccountCookies
{
    public const string REFRESH = '__Secure-slim_refresh';
    public const string NONCE = '__Secure-slim_csrf';

    /**
     * Reads one well-formed typed cookie without accepting ambiguous duplicate values
     */
    public static function read(ServerRequestInterface $request, string $name): ?string
    {
        $result = null;
        foreach ($request->getHeader('Cookie') as $line) {
            foreach (explode(';', $line) as $pair) {
                [$key, $value] = array_pad(explode('=', trim($pair), 2), 2, '');
                if (trim($key) !== $name) {
                    continue;
                }

                if ($result !== null || preg_match('/\A[0-9a-f]{64}\z/', $value) !== 1) {
                    throw SafeHttpFailure::fromNative(403);
                }

                $result = $value;
            }
        }

        return $result;
    }

    /**
     * Fixes cookie scope, flags and optional expiration for this browser API
     */
    public static function header(string $name, #[SensitiveParameter] string $value, ?int $expiry = null): string
    {
        $expires = $expiry === null ? '' : '; Expires='.gmdate('D, d M Y H:i:s', $expiry).' GMT';

        return $name.'='.$value.'; Path=/api/v1/auth; Secure; HttpOnly; SameSite=Strict'.$expires;
    }
}
