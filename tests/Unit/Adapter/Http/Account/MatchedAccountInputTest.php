<?php

declare(strict_types=1);

namespace Tests\Unit\Adapter\Http\Account;

use App\Adapter\Http\Account\AccountInput;
use App\Adapter\Http\Api\V1\Role\CreateCustomRoleAction;
use App\Adapter\Http\Api\V1\Role\ListRolesAction;
use Fight\Common\Adapter\Http\Error\SafeHttpFailure;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Slim\Factory\AppFactory;
use Slim\Psr7\Factory\ResponseFactory;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Psr7\Factory\StreamFactory;
use Slim\Routing\RouteContext;

/**
 * Class MatchedAccountInputTest
 */
final class MatchedAccountInputTest extends TestCase
{
    /**
     * Accepts only input admitted by the matched Action's Common validation rules
     */
    #[DataProvider('inputs')]
    public function testValidatesAgainstTheMatchedAction(?string $action, string $body, ?string $failure): void
    {
        $request = new ServerRequestFactory()->createServerRequest('POST', '/roles')
            ->withHeader('Content-Type', 'application/json')
            ->withBody(new StreamFactory()->createStream($body));
        $app = AppFactory::create(new ResponseFactory());
        $app->post('/roles', ($action ?? CreateCustomRoleAction::class).':handle');
        $request = $app->addRoutingMiddleware()->performRouting($request);
        if ($action === null) {
            $request = $request->withoutAttribute(RouteContext::ROUTE);
        }
        $handler = $this->createMock(RequestHandlerInterface::class);
        $response = new ResponseFactory()->createResponse(201);
        if ($failure !== null) {
            $this->expectException($failure);
            $handler->expects(self::never())->method('handle');
        } else {
            $handler->expects(self::once())->method('handle')->with(self::callback(
                static fn (ServerRequestInterface $request): bool =>
                    $request->getAttribute(AccountInput::class) === ['name' => 'ROLE_VALID']
            ))->willReturn($response);
        }

        self::assertSame($response, new AccountInput()->process($request, $handler));
    }

    /**
     * Provides closed-object and field-rule failures, and one admitted body
     *
     * @return iterable<array{?string, string, ?class-string<\Throwable>}>
     */
    public static function inputs(): iterable
    {
        yield [CreateCustomRoleAction::class, '{"name":"ROLE_VALID"}', null];
        yield [CreateCustomRoleAction::class, '{"other":"ROLE_VALID"}', SafeHttpFailure::class];
        yield [CreateCustomRoleAction::class, '{"name":true}', SafeHttpFailure::class];
        yield [ListRolesAction::class, '{"name":"ROLE_VALID"}', LogicException::class];
        yield [null, '{"name":"ROLE_VALID"}', LogicException::class];
    }
}
