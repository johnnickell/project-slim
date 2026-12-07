<?php

declare(strict_types=1);

namespace App\Adapter\Http;

use App\Adapter\Http\Account\AccountTransport;
use Fight\Common\Application\Error\Exception\ResourceNotFound;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Class IndexAction
 *
 * Presents the public workspace
 */
final readonly class IndexAction
{
    /**
     * Constructs IndexAction
     */
    public function __construct(private string $shellFile, private ?AccountTransport $account = null)
    {
    }

    /**
     * Handles the root interaction
     */
    public function handle(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $enabled = $this->account?->origin($request) !== null;
        if (!$enabled && $request->getUri()->getPath() !== '/') {
            throw new ResourceNotFound('Account pages require the configured HTTPS preview.');
        }

        if (!is_file($this->shellFile) || ($html = file_get_contents($this->shellFile)) === false) {
            // Startup probes check Slim before the frontend build runs.
            $response->getBody()->write('Fight Slim starter is ready.');

            return $response->withHeader('Content-Type', 'text/plain; charset=UTF-8')
                ->withHeader('Cache-Control', 'no-store');
        }

        if ($enabled) {
            $html = str_replace('<div id="root"></div>', '<div id="root" data-account-schema="2"></div>', $html);
        }

        $response->getBody()->write($html);

        return $response->withHeader('Content-Type', 'text/html; charset=UTF-8')
            ->withHeader('Cache-Control', $enabled ? 'no-store' : 'no-cache');
    }
}
