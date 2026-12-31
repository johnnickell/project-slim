<?php

declare(strict_types=1);

namespace Tests\Unit\Adapter\Http\Api\V1\Validation;

use App\Adapter\Http\Api\V1\Validation\ValidationAction;
use App\Adapter\Http\Responder\Api\V1\AccountResponder;
use Fight\Common\Adapter\Http\Psr17\JSendResponseFactory;
use Fight\Common\Application\Error\Exception\ResourceNotFound;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Slim\Psr7\Factory\ResponseFactory;
use Slim\Psr7\Factory\StreamFactory;

/**
 * Class ValidationActionTest
 */
final class ValidationActionTest extends TestCase
{
    /**
     * Rejects a noncanonical form name before looking up metadata
     */
    public function testRejectsNoncanonicalFormName(): void
    {
        $responder = new AccountResponder(new JSendResponseFactory(new ResponseFactory(), new StreamFactory()));
        $action = new ValidationAction($responder, __DIR__);

        $this->expectException(ResourceNotFound::class);
        $action->handle(
            $this->createStub(ServerRequestInterface::class),
            $this->createStub(ResponseInterface::class),
            ['form' => 'Login']
        );
    }
}
