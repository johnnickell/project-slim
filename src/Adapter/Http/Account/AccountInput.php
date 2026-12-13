<?php

declare(strict_types=1);

namespace App\Adapter\Http\Account;

use Closure;
use Fight\Common\Adapter\Http\Error\SafeHttpFailure;
use Fight\Common\Application\Attribute\Validation;
use Fight\Common\Application\Validation\Exception\ValidationException;
use Fight\Common\Application\Validation\ValidationService;
use JsonException;
use LogicException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use ReflectionMethod;
use Slim\Routing\RouteContext;
use stdClass;

/**
 * Class AccountInput
 */
final readonly class AccountInput implements MiddlewareInterface
{
    /**
     * Constructs AccountInput
     *
     * @param AccountForm|null $form        Uses matched Action metadata when no legacy form is supplied
     * @param Closure          $scanStrings Runs preg_match_all or an equivalent with by-reference offset matches
     */
    public function __construct(
        private ?AccountForm $form = null,
        private Closure $scanStrings = preg_match_all(...)
    ) {
    }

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
            $object = json_decode($body, false, 2, JSON_THROW_ON_ERROR);
            if (!$object instanceof stdClass) {
                throw SafeHttpFailure::badRequest();
            }

            $input = [];
            foreach (get_object_vars($object) as $key => $value) {
                if (!is_string($key) || !(is_string($value) || is_bool($value))) {
                    throw SafeHttpFailure::badRequest();
                }

                $input[$key] = $value;
            }

            // JSON decoding alone discards duplicate members. In a flat object each key string is followed by ':'.
            $pattern = <<<'REGEX'
                ~"(?:[^"\\]++|\\.)*+"~s
                REGEX;
            $strings = [];
            if (($this->scanStrings)($pattern, $body, $strings, PREG_OFFSET_CAPTURE) === false) {
                throw SafeHttpFailure::badRequest();
            }
            /** @var array{0: list<array{string, int}>} $strings */
            $keyCount = 0;
            foreach ($strings[0] as [$text, $offset]) {
                if (str_starts_with(ltrim(substr($body, $offset + strlen($text))), ':')) {
                    ++$keyCount;
                }
            }

            if ($keyCount !== count($input)) {
                throw SafeHttpFailure::badRequest();
            }
        } catch (JsonException) {
            throw SafeHttpFailure::badRequest();
        }

        $validated = $this->form?->validate($input) ?? self::validateMatchedAction($request, $input);

        return $handler->handle($request->withAttribute(self::class, $validated));
    }

    /**
     * Validates a closed input object using only the matched Action's body rules
     *
     * @param ServerRequestInterface   $request The matched HTTP request
     * @param array<string, bool|string> $input   The parsed JSON object
     *
     * @return array<string, mixed>
     */
    private static function validateMatchedAction(ServerRequestInterface $request, array $input): array
    {
        $action = RouteContext::fromRequest($request)->getRoute()?->getCallable();
        if (!is_string($action) || !str_ends_with($action, ':handle')) {
            throw new LogicException('Invalid Action for matched input validation.');
        }

        $declarations = new ReflectionMethod(substr($action, 0, -strlen(':handle')), 'handle')
            ->getAttributes(Validation::class);
        if (count($declarations) !== 1) {
            throw new LogicException('Matched Action requires one Validation declaration.');
        }

        $rules = $declarations[0]->newInstance()->rules();
        if (count($input) !== count($rules) || array_diff(array_keys($input), array_column($rules, 'field')) !== []) {
            throw SafeHttpFailure::badRequest();
        }

        try {
            return new ValidationService()->validate($input, $rules)->toArray();
        } catch (ValidationException) {
            throw SafeHttpFailure::badRequest();
        }
    }
}
