<?php

declare(strict_types=1);

namespace App\Adapter\Http\Account;

use Psr\Http\Message\ServerRequestInterface;

/**
 * Class AccountTransport
 *
 * Recognizes the configured direct HTTPS origin or this checkout's private TLS relay.
 */
final readonly class AccountTransport
{
    /**
     * Constructs AccountTransport
     *
     * @phpstan-param \Closure(): ?string $configuredOrigin
     * @phpstan-param \Closure(): list<string> $relayAddresses
     */
    public function __construct(private \Closure $configuredOrigin, private \Closure $relayAddresses)
    {
    }

    /**
     * Returns the configured origin only for an accepted transport and exact authority
     */
    public function origin(ServerRequestInterface $request): ?string
    {
        $forwarding = ['Forwarded', 'X-Forwarded-Host', 'X-Forwarded-Proto', 'X-Forwarded-Port', 'X-Original-Host'];
        foreach ($forwarding as $header) {
            if ($request->hasHeader($header)) {
                return null;
            }
        }

        $server = $request->getServerParams();
        if (!in_array($server['HTTPS'] ?? null, ['on', '1'], true)) {
            $peer = $server['REMOTE_ADDR'] ?? null;
            if (in_array($peer, [null, '127.0.0.1', '::1'], true)) {
                return null;
            }

            // The private Compose relay is the TCP peer for the preview's TLS gateway.
            $addresses = ($this->relayAddresses)();
            if (count($addresses) !== 1 || $peer !== $addresses[0]) {
                return null;
            }
        }

        $origin = ($this->configuredOrigin)();

        return $origin !== null && $request->getHeader('Host') === [substr($origin, 8)] ? $origin : null;
    }
}
