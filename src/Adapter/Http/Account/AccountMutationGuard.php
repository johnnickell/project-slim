<?php

declare(strict_types=1);

namespace App\Adapter\Http\Account;

use App\Adapter\Persistence\Account\PostgresLoginThrottle;
use Fight\Common\Adapter\Http\Error\SafeHttpFailure;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Throwable;

/**
 * Class AccountMutationGuard
 */
final readonly class AccountMutationGuard implements MiddlewareInterface
{
    /**
     * Constructs AccountMutationGuard
     */
    public function __construct(
        private BrowserCsrf $csrf,
        private PostgresLoginThrottle $throttle,
        private string $operation,
        private bool $requiresCsrf = true
    ) {
    }

    /**
     * @inheritDoc
     */
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        if (
            !is_array($request->getAttribute(AccountInput::class))
            || ($this->requiresCsrf && !$this->csrf->accepts($request))
        ) {
            throw SafeHttpFailure::fromNative(403);
        }

        try {
            $allowed = $this->throttle->allowsEndpoint($this->operation);
        } catch (Throwable) {
            throw SafeHttpFailure::unavailable(60);
        }

        if (!$allowed) {
            throw SafeHttpFailure::tooManyRequests(900);
        }

        return $handler->handle($request);
    }
}
