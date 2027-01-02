<?php

declare(strict_types=1);

namespace Tests\Unit\Adapter\Http\Catalog;

use App\Adapter\Http\Api\V1\Role\CreateCustomRoleAction;
use App\Adapter\Http\Api\V1\Role\GrantRolePermissionAction;
use App\Adapter\Http\Api\V1\Role\RemoveCustomRoleAction;
use App\Adapter\Http\Api\V1\Role\RenameCustomRoleAction;
use App\Adapter\Http\Api\V1\Role\RevokeRolePermissionAction;
use App\Adapter\Http\Attribute\OpenApiOperation;
use App\Adapter\Http\Attribute\OpenApiResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * Class RoleWriteMetadataTest
 */
final class RoleWriteMetadataTest extends TestCase
{
    /**
     * Keeps each published ID, caller input and safe response on its owning entry points
     *
     * @phpstan-param class-string $action
     * @phpstan-param list<string> $fields
     * @phpstan-param list<string> $pathParameters
     * @phpstan-param list<string> $successFields
     */
    #[DataProvider('operations')]
    public function testRoleWriteContract(
        string $action,
        string $operationId,
        array $fields,
        array $pathParameters,
        int $status,
        array $successFields
    ): void {
        $operations = new ReflectionMethod($action, 'handle')->getAttributes(OpenApiOperation::class);
        self::assertCount(1, $operations);
        $operation = $operations[0]->newInstance();
        self::assertSame($operationId, $operation->operationId());
        self::assertSame('bearer', $operation->security());
        self::assertSame($fields, array_keys($operation->bodyProperties()));
        self::assertSame($pathParameters, $operation->uuidPathParameters());
        if (in_array('confirm', $fields, true)) {
            self::assertTrue($operation->bodyProperties()['confirm']['const']);
        }

        $declared = [];
        $responder = new ReflectionMethod($operation->responder(), 'respond');
        foreach ($responder->getAttributes(OpenApiResponse::class) as $entry) {
            $response = $entry->newInstance();
            if ($response->operationId() === $operationId) {
                $declared[] = $response;
            }
        }
        self::assertCount(1, $declared);
        $response = $declared[0];
        self::assertSame($status, $response->status());
        self::assertSame($successFields, $response->successData()['required'] ?? []);
        $errors = array_keys($response->failures());
        sort($errors);
        $expectedErrors = $pathParameters === [] ? [400, 401, 403, 409, 413, 415, 500] : [
            400, 401, 403, 404, 409, 413, 415, 500
        ];
        self::assertSame($expectedErrors, $errors);
        self::assertStringContainsString('WWW-Authenticate: Bearer', $response->failures()[401]);
        if ($operationId === 'account_role_grant') {
            self::assertStringContainsString('ineligible Permission', $response->failures()[409]);
        }
    }

    /**
     * Lists the five approved wire contracts
     *
     * @return iterable<array{class-string, string, list<string>, list<string>, int, list<string>}>
     */
    public static function operations(): iterable
    {
        yield [CreateCustomRoleAction::class, 'account_role_create', ['name'], [], 201, ['role_id']];
        yield [RenameCustomRoleAction::class, 'account_role_rename', ['name', 'expected_revision'], ['roleId'],
            200, ['role_id', 'name', 'managed', 'revision']];
        yield [RemoveCustomRoleAction::class, 'account_role_remove', ['expected_revision', 'confirm'],
            ['roleId'], 200, []];
        yield [GrantRolePermissionAction::class, 'account_role_grant', ['expected_revision', 'confirm'],
            ['roleId', 'permissionId'], 200, ['revision']];
        yield [RevokeRolePermissionAction::class, 'account_role_revoke', ['expected_revision', 'confirm'],
            ['roleId', 'permissionId'], 200, ['revision']];
    }
}
