<?php

declare(strict_types=1);

namespace App\Adapter\Http\Attribute;

use Attribute;

/**
 * Class OpenApiResponse
 */
#[Attribute(Attribute::TARGET_METHOD | Attribute::IS_REPEATABLE)]
final readonly class OpenApiResponse
{
    public const array ROLE_WRITE_FAILURES = [
        400 => 'Invalid path identifier, JSON fields, revision or required confirmation.',
        401 => 'Current Bearer authentication required. Includes WWW-Authenticate: Bearer.',
        403 => 'Grant absent or Origin or query input refused.',
        413 => 'JSON body exceeds the allowed size.',
        415 => 'Expected application/json.',
        500 => 'Internal server error. The write may have committed; verify before trying again.'
    ];

    /**
     * Constructs OpenApiResponse
     *
     * The response uses no-store JSend with a correlation ID and no Set-Cookie.
     *
     * @phpstan-param array<string, mixed> $successData
     * @phpstan-param array<int, string> $failures Safe JSend fail with data.message for 4xx, error with message for 5xx
     * @phpstan-param array<int, array<string, mixed>> $failureData Additional data schema by failure status
     */
    public function __construct(
        private string $operationId,
        private int $status,
        private array $successData,
        private array $failures,
        private array $failureData = []
    ) {
    }

    /**
     * Returns the identifier of the operation this response describes
     */
    public function operationId(): string
    {
        return $this->operationId;
    }

    /**
     * Returns the success HTTP status
     */
    public function status(): int
    {
        return $this->status;
    }

    /**
     * Returns the success data schema
     *
     * @phpstan-return array<string, mixed>
     */
    public function successData(): array
    {
        return $this->successData;
    }

    /**
     * Returns the failure descriptions by HTTP status
     *
     * @phpstan-return array<int, string>
     */
    public function failures(): array
    {
        return $this->failures;
    }

    /**
     * Returns additional failure data schemas by HTTP status
     *
     * @phpstan-return array<int, array<string, mixed>>
     */
    public function failureData(): array
    {
        return $this->failureData;
    }
}
