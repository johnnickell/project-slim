<?php

declare(strict_types=1);

namespace App\Adapter\Http\Account;

use Fight\Common\Adapter\Http\Error\SafeHttpErrorPolicy;
use Fight\Common\Adapter\Http\Error\SafeHttpFailure;
use Fight\Common\Adapter\Http\Psr17\JSendResponseFactory;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Throwable;

/**
 * Class AccountApiBoundary
 */
final readonly class AccountApiBoundary implements MiddlewareInterface
{
    private const string CSP = self::SOURCES.self::RESOURCES."form-action 'none'; frame-ancestors 'none'";
    private const string SOURCES = "default-src 'none'; script-src 'self'; style-src 'self'; connect-src 'self'; ";
    private const string RESOURCES = "img-src 'self' data:; font-src 'self'; object-src 'none'; base-uri 'none'; ";

    /**
     * Constructs AccountApiBoundary
     */
    public function __construct(
        private AccountTransport $transport,
        private JSendResponseFactory $responses,
        private SafeHttpErrorPolicy $policy
    ) {
    }

    /**
     * Checks the path scope for account API response and input policies to the versioned surface
     */
    public static function includes(ServerRequestInterface $request): bool
    {
        $path = $request->getUri()->getPath();

        return $path === '/api/v1' || str_starts_with($path, '/api/v1/');
    }

    /**
     * @inheritDoc
     */
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        if (!self::includes($request)) {
            $response = $handler->handle($request);

            $page = in_array($request->getUri()->getPath(), [
                '/', '/activate', '/sign-in', '/reset-password', '/reset-password/complete',
                '/change-password', '/sessions', '/roles', '/permissions'
            ], true);

            return $page ? $this->headers($response) : $response;
        }

        $provided = $request->getHeaderLine('X-Correlation-ID');
        $correlation = preg_match('/\A[0-9a-f]{32}\z/', $provided) === 1 ? $provided : bin2hex(random_bytes(16));
        try {
            $origin = $this->transport->origin($request);
            if ($origin === null) {
                [$status, $envelope, $headers] = $this->policy->present(SafeHttpFailure::fromNative(403));
                $response = $this->responses->fromEnvelope($envelope, $status, $headers);
            } else {
                $response = $handler->handle($request->withAttribute(AccountTransport::class, $origin));
            }
        } catch (Throwable) {
            [$status, $envelope, $headers] = $this->policy->fallback();
            $response = $this->responses->fromEnvelope($envelope, $status, $headers);
        }

        return $this->headers($response)
            ->withHeader('Cache-Control', 'no-store')->withHeader('X-Correlation-ID', $correlation);
    }

    /**
     * Applies browser headers to both successful and rejected messages
     */
    private function headers(ResponseInterface $response): ResponseInterface
    {
        return $response->withHeader('Content-Security-Policy', self::CSP)
            ->withHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=(), usb=()')
            ->withHeader('Cross-Origin-Opener-Policy', 'same-origin')
            ->withHeader('Cross-Origin-Resource-Policy', 'same-origin')
            ->withHeader('Referrer-Policy', 'no-referrer')
            ->withHeader('X-Content-Type-Options', 'nosniff')->withHeader('X-Frame-Options', 'DENY');
    }
}
