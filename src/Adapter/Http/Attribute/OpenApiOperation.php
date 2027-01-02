<?php

declare(strict_types=1);

namespace App\Adapter\Http\Attribute;

use Attribute;

/**
 * Class OpenApiOperation
 *
 * Declares the operation paired with the matched Slim route, without exporting a document.
 */
#[Attribute(Attribute::TARGET_METHOD)]
final readonly class OpenApiOperation
{
    public const array ROLE_NAME = [
        '$ref'      => '#/components/schemas/Fight.AccessControl.RoleName',
        'maxLength' => 255
    ];
    public const array ROLE_REVISION = ['$ref' => '#/components/schemas/Fight.AccessControl.RoleRevision'];
    public const array CONFIRMED = ['type' => 'boolean', 'const' => true];
    public const array UUID = [
        'type'    => 'string',
        'format'  => 'uuid',
        'pattern' => '^[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}(?![\\s\\S])'
    ];

    /**
     * Constructs OpenApiOperation
     *
     * JSON properties and path parameters are required. Additional body properties are not accepted.
     *
     * @phpstan-param class-string $responder
     * @phpstan-param array<string, array<string, mixed>> $bodyProperties
     * @phpstan-param list<string> $uuidPathParameters
     * @phpstan-param array<string, array<string, mixed>> $queryParameters
     */
    public function __construct(
        private string $operationId,
        private string $summary,
        private string $responder,
        private array $bodyProperties,
        private array $uuidPathParameters = [],
        private string $security = 'bearer',
        private string $origin = 'Exact same HTTPS Origin required',
        private array $queryParameters = []
    ) {
    }

    /**
     * Returns the operation identifier
     */
    public function operationId(): string
    {
        return $this->operationId;
    }

    /**
     * Returns the operation summary
     */
    public function summary(): string
    {
        return $this->summary;
    }

    /**
     * Returns the class that describes the operation response
     *
     * @phpstan-return class-string
     */
    public function responder(): string
    {
        return $this->responder;
    }

    /**
     * Returns the required JSON body properties
     *
     * @phpstan-return array<string, array<string, mixed>>
     */
    public function bodyProperties(): array
    {
        return $this->bodyProperties;
    }

    /**
     * Returns the names of required UUID path parameters
     *
     * @phpstan-return list<string>
     */
    public function uuidPathParameters(): array
    {
        return $this->uuidPathParameters;
    }

    /**
     * Returns the security scheme
     */
    public function security(): string
    {
        return $this->security;
    }

    /**
     * Returns the description of the Origin requirement
     */
    public function origin(): string
    {
        return $this->origin;
    }

    /**
     * Returns the query parameter schemas
     *
     * @phpstan-return array<string, array<string, mixed>>
     */
    public function queryParameters(): array
    {
        return $this->queryParameters;
    }
}
