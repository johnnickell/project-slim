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
        $origin = ($this->configuredOrigin)();
        if ($origin === null || $request->getHeader('Host') !== [substr($origin, 8)]) {
            return null;
        }

        $forwarding = ['Forwarded', 'X-Forwarded-Host', 'X-Forwarded-Proto', 'X-Forwarded-Port', 'X-Original-Host'];
        foreach ($forwarding as $header) {
            if ($request->hasHeader($header)) {
                return null;
            }
        }

        $server = $request->getServerParams();
        if (in_array($server['HTTPS'] ?? null, ['on', '1'], true)) {
            return $origin;
        }

        // The preview gateway accepts only TLS and connects to a Unix socket. Its private Compose relay
        // is the TCP peer here. Never derive TLS or peer identity from a caller-supplied forwarding header.
        $addresses = ($this->relayAddresses)();

        return count($addresses) === 1 && ($server['REMOTE_ADDR'] ?? null) === $addresses[0] ? $origin : null;
    }
}
