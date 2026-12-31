<?php

declare(strict_types=1);

namespace App\Adapter\Http\Account;

use Fight\Common\Adapter\Http\Error\SafeHttpFailure;
use Fight\Common\Application\Attribute\Validation;
use Fight\Common\Application\Error\Exception\InvalidInput;
use Fight\Common\Application\Validation\Data\JsonObjectDecoder;
use Fight\Common\Application\Validation\Exception\ValidationException;
use Fight\Common\Application\Validation\ValidationService;
use LogicException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use ReflectionMethod;
use Slim\Routing\RouteContext;

/**
 * Class AccountInput
 */
final readonly class AccountInput implements MiddlewareInterface
{
    /**
     * Extracts one bounded bearer credential without accepting alternate transport
     */
    public static function bearer(ServerRequestInterface $request): string
    {
        $authorization = $request->getHeader('Authorization');
        if (
            count($authorization) !== 1 || strlen($authorization[0]) > 2055 || preg_match(
                '/\ABearer ([a-zA-Z0-9_-]+\.[a-zA-Z0-9_-]+\.[a-zA-Z0-9_-]+)\z/',
                $authorization[0],
                $matches
            ) !== 1
        ) {
            throw new \Fight\Common\Application\Error\Exception\AuthenticationRequired();
        }

        return $matches[1];
    }

    /**
     * @inheritDoc
     */
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $type = $request->getHeader('Content-Type');
        if (
            count($type) !== 1 || preg_match('~\Aapplication/json(?:;\s*charset=utf-8)?\z~i', $type[0]) !== 1
            || $request->hasHeader('Content-Encoding')
        ) {
            throw SafeHttpFailure::unsupportedMediaType();
        }

        $stream = $request->getBody();
        $body = '';
        do {
            $chunk = $stream->read(65537 - strlen($body));
            $body .= $chunk;
            if (strlen($body) > 65536) {
                throw SafeHttpFailure::payloadTooLarge();
            }

            if ($chunk === '' && !$stream->eof()) {
                throw SafeHttpFailure::badRequest();
            }
        } while ($chunk !== '');

        try {
            $input = JsonObjectDecoder::decode($body);
            $callable = RouteContext::fromRequest($request)->getRoute()?->getCallable();
            if (!is_string($callable) || !str_ends_with($callable, ':handle')) {
                throw new LogicException('Invalid Action for matched input validation.');
            }

            $action = substr($callable, 0, -strlen(':handle'));
            $validated = new ValidationService()->validateDeclared($input, self::validationFor($action));
        } catch (InvalidInput | ValidationException) {
            throw SafeHttpFailure::badRequest();
        }

        return $handler->handle($request->withAttribute(self::class, $validated->toArray()));
    }

    /**
     * Reads the matched Action's body declaration
     */
    private static function validationFor(string $action): Validation
    {
        $declarations = new ReflectionMethod($action, 'handle')->getAttributes(Validation::class);
        if (count($declarations) !== 1) {
            throw new LogicException('Matched Action requires one Validation declaration.');
        }

        return $declarations[0]->newInstance();
    }
}
