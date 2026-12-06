<?php

declare(strict_types=1);

namespace App\Adapter\Http;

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
    public function __construct(private string $shellFile)
    {
    }

    /**
     * Handles the root interaction
     */
    public function handle(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        if (!is_file($this->shellFile) || ($html = file_get_contents($this->shellFile)) === false) {
            // Startup probes check Slim before the frontend build runs.
            $response->getBody()->write('Fight Slim starter is ready.');

            return $response->withHeader('Content-Type', 'text/plain; charset=UTF-8')
                ->withHeader('Cache-Control', 'no-store');
        }

        $response->getBody()->write($html);

        return $response->withHeader('Content-Type', 'text/html; charset=UTF-8')
            ->withHeader('Cache-Control', 'no-cache');
    }
}
