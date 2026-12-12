<?php

declare(strict_types=1);

namespace App\Adapter\Http\Action\Web;

use App\Adapter\Http\Account\AccountTransport;
use App\Adapter\Http\Responder\Web\HomeResponder;
use Fight\Common\Application\Error\Exception\ResourceNotFound;
use GuzzleHttp\Psr7\Header;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Class HomeAction
 *
 * Selects readiness or the browser shell
 */
final readonly class HomeAction
{
    /**
     * Constructs HomeAction
     */
    public function __construct(
        private string $manifestFile,
        private AccountTransport $accountTransport,
        private HomeResponder $homeResponder
    ) {
    }

    /**
     * Handles the public root or an eligible page on the configured account origin
     */
    public function handle(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $root = $request->getUri()->getPath() === '/';
        if (!$root && !$this->acceptsPage($request)) {
            throw new ResourceNotFound('Page not found.');
        }

        $accountEnabled = $this->accountTransport->origin($request) !== null;
        if (!$root && !$accountEnabled) {
            throw new ResourceNotFound('Page not found.');
        }

        $assets = $this->assets();
        if ($assets === null) {
            if (!$root) {
                throw new ResourceNotFound('Page not found.');
            }

            return $this->homeResponder->ready($response);
        }

        return $this->homeResponder->respond($response, $accountEnabled, $assets['script'], $assets['styles']);
    }

    /**
     * Checks whether the request is for a browser page rather than a transport, asset or operational path
     */
    private function acceptsPage(ServerRequestInterface $request): bool
    {
        $path = rawurldecode($request->getUri()->getPath());
        $reserved = '~\A/(?:api|mcp|build|assets|app|healthz?|readyz?|metrics)(?:/|\z)~i';
        if (str_contains($path, '.') || preg_match($reserved, $path) === 1) {
            return false;
        }

        $htmlQuality = 0.0;
        $jsonQuality = 0.0;
        /** @var list<array<int|string, string>> $acceptRanges */
        $acceptRanges = Header::parse($request->getHeader('Accept'));
        foreach ($acceptRanges as $acceptRange) {
            $range = array_change_key_case($acceptRange);
            $mediaType = strtolower($range[0] ?? '');
            $quality = (float) ($range['q'] ?? 1);
            if ($mediaType === 'text/html') {
                $htmlQuality = max($htmlQuality, $quality);
            } elseif ($mediaType === 'application/json' || str_ends_with($mediaType, '+json')) {
                $jsonQuality = max($jsonQuality, $quality);
            }
        }

        return $htmlQuality > $jsonQuality;
    }

    /**
     * Reads the built entry and its styles from Vite's asset manifest
     *
     * @return array{script: string, styles: list<string>}|null
     */
    private function assets(): ?array
    {
        $manifest = is_file($this->manifestFile) ? file_get_contents($this->manifestFile) : false;
        if ($manifest === false) {
            return null;
        }

        $contents = json_decode($manifest, true);
        $entry = is_array($contents) ? ($contents['src/main.tsx'] ?? null) : null;
        if (!is_array($entry)) {
            return null;
        }

        $script = $entry['file'] ?? null;
        $styles = $entry['css'] ?? null;
        if (
            !is_string($script) || preg_match('~\Aassets/[a-zA-Z0-9_-]+\.js\z~', $script) !== 1
            || !is_array($styles) || !array_is_list($styles) || $styles === []
        ) {
            return null;
        }
        $stylesheets = [];
        foreach ($styles as $stylesheet) {
            if (!is_string($stylesheet) || preg_match('~\Aassets/[a-zA-Z0-9_-]+\.css\z~', $stylesheet) !== 1) {
                return null;
            }
            $stylesheets[] = $stylesheet;
        }

        return ['script' => $script, 'styles' => $stylesheets];
    }
}
