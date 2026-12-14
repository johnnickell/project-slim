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
        public string $operationId,
        public string $summary,
        public string $responder,
        public array $bodyProperties,
        public array $uuidPathParameters = [],
        public string $security = 'bearer',
        public string $origin = 'Exact same HTTPS Origin required',
        public array $queryParameters = []
    ) {
    }
}
