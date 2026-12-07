<?php

declare(strict_types=1);

namespace App\Adapter\Http\Account;

use Fight\AccessControl\Application\AccessControl\Timing\Service\Clock;
use Psr\Http\Message\ServerRequestInterface;
use SensitiveParameter;

/**
 * Class BrowserCsrf
 */
final readonly class BrowserCsrf
{
    private const int LIFETIME = 900;

    /**
     * Constructs BrowserCsrf
     */
    public function __construct(#[SensitiveParameter] private string $key, private Clock $clock)
    {
    }

    /**
     * Creates a short-lived proof for one browser nonce
     *
     * @return array{proof: string, expires_at: int}
     */
    public function issue(#[SensitiveParameter] string $nonce): array
    {
        $expiry = $this->clock->now()->getTimestamp() + self::LIFETIME;

        return ['proof' => $this->mac($nonce, $expiry), 'expires_at' => $expiry];
    }

    /**
     * Verifies exactly one proof against its current browser nonce
     */
    public function accepts(ServerRequestInterface $request): bool
    {
        $nonce = AccountCookies::read($request, AccountCookies::NONCE);
        $proof = $request->getHeaderLine('X-CSRF-Proof');
        if ($nonce === null || preg_match('/\A([1-9][0-9]{0,9})\.[0-9a-f]{64}\z/', $proof, $matches) !== 1) {
            return false;
        }

        $expiry = (int) $matches[1];
        $now = $this->clock->now()->getTimestamp();

        return $expiry > $now && $expiry <= $now + self::LIFETIME && hash_equals($this->mac($nonce, $expiry), $proof);
    }

    /**
     * Computes the MAC for the protocol purpose, nonce and expiry with the checkout's separate CSRF key
     */
    private function mac(#[SensitiveParameter] string $nonce, int $expiry): string
    {
        return $expiry.'.'.hash_hmac('sha256', 'slim/browser-csrf/v1:'.$nonce.':'.$expiry, $this->key);
    }
}
