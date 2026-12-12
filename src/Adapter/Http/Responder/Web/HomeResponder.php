<?php

declare(strict_types=1);

namespace App\Adapter\Http\Responder\Web;

use Fight\Common\Application\Templating\TemplateEngine;
use Psr\Http\Message\ResponseInterface;

/**
 * Class HomeResponder
 *
 * Presents the browser shell and startup readiness
 */
final readonly class HomeResponder
{
    /**
     * Constructs HomeResponder
     */
    public function __construct(private TemplateEngine $templateEngine)
    {
    }

    /**
     * Renders the shell with root-relative built assets
     *
     * @param ResponseInterface $response
     * @param boolean $accountEnabled
     * @param string $script
     * @param array $styles
     *
     * @phpstan-param list<string> $styles
     */
    public function respond(
        ResponseInterface $response,
        bool $accountEnabled,
        string $script,
        array $styles
    ): ResponseInterface {
        $response->getBody()->write($this->templateEngine->render('index.html.twig', [
            'accountEnabled' => $accountEnabled,
            'script'         => $script,
            'styles'         => $styles
        ]));

        return $response->withHeader('Content-Type', 'text/html; charset=UTF-8')
            ->withHeader('Cache-Control', $accountEnabled ? 'no-store' : 'no-cache');
    }

    /**
     * Returns readiness before the frontend bundle exists
     */
    public function ready(ResponseInterface $response): ResponseInterface
    {
        $response->getBody()->write('Fight Slim starter is ready.');

        return $response->withHeader('Content-Type', 'text/plain; charset=UTF-8')
            ->withHeader('Cache-Control', 'no-store');
    }
}
