<?php

declare(strict_types=1);

namespace App\Adapter\Http\Api\V1\Validation;

use App\Adapter\Http\Responder\Api\V1\AccountResponder;
use Fight\Common\Application\Error\Exception\ResourceNotFound;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use RuntimeException;

/**
 * Class ValidationAction
 */
final readonly class ValidationAction
{
    /**
     * Constructs ValidationAction
     */
    public function __construct(private AccountResponder $accountResponder, private string $directory)
    {
    }

    /**
     * Returns the generated metadata for a published form
     *
     * @phpstan-param array<string, string> $arguments
     */
    public function handle(
        ServerRequestInterface $request,
        ResponseInterface $response,
        array $arguments
    ): ResponseInterface {
        $formName = $arguments['form'] ?? '';
        $path = $this->directory.'/'.$formName.'.validations.json';
        if (preg_match('/\A[a-z][a-z0-9_]{0,63}\z/', $formName) !== 1 || !is_file($path)) {
            throw new ResourceNotFound('Public form unavailable.');
        }

        $contents = @file_get_contents($path);
        if ($contents === false) {
            throw new RuntimeException('Cannot read public form metadata.');
        }

        /** @var array<string, mixed> $schema Files are verified by the build */
        $schema = json_decode($contents, true, flags: JSON_THROW_ON_ERROR);

        return $this->accountResponder->respond($schema);
    }
}
