<?php

declare(strict_types=1);

namespace Tests\Unit\Adapter\Http\Api\V1\Invitation;

use App\Adapter\Http\Account\AccountInput;
use App\Adapter\Http\Api\V1\Invitation\IssueInvitationAction;
use App\Adapter\Http\Attribute\OpenApiOperation;
use App\Adapter\Http\Attribute\OpenApiResponse;
use App\Adapter\Http\Responder\Api\V1\AccountResponder;
use App\Adapter\Http\Responder\Api\V1\Invitation\InvitationResponder;
use App\Application\Account\AccountPrincipal;
use Fight\AccessControl\Domain\AccessControl\RefreshSession\RefreshSessionId;
use Fight\AccessControl\Domain\AccessControl\User\Command\InvitePendingUser;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\Common\Adapter\Http\Error\SafeHttpFailure;
use Fight\Common\Adapter\Http\Psr17\JSendResponseFactory;
use Fight\Common\Adapter\Persistence\Doctrine\Exception\DbalTransactionOutcomeUncertain;
use Fight\Common\Application\Messaging\Command\CommandBus;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ServerRequestInterface;
use ReflectionMethod;
use RuntimeException;
use Slim\Psr7\Factory\ResponseFactory;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Psr7\Factory\StreamFactory;

/**
 * Class IssueInvitationActionTest
 */
final class IssueInvitationActionTest extends TestCase
{
    /**
     * Returns the same identifier that was dispatched with the admitted actor
     */
    public function testDispatchesOneInvitationWithTheAdmittedActorAndReturnsTheAllocatedId(): void
    {
        $actor = UserId::generate();
        $issued = null;
        $bus = $this->createMock(CommandBus::class);
        $bus->expects(self::once())->method('execute')->willReturnCallback(
            static function (InvitePendingUser $command) use ($actor, &$issued): void {
                self::assertTrue($actor->equals($command->getActorId()));
                self::assertSame('invitee@example.test', $command->getEmail()->toString());
                $issued = $command->getUserId()->toString();
            }
        );

        $response = new IssueInvitationAction($bus, $this->responder())->handle(
            $this->request($actor, 'invitee@example.test')
        );

        self::assertSame(202, $response->getStatusCode());
        self::assertNotNull($issued);
        $body = json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR);
        self::assertSame(['status' => 'success', 'data' => ['user_id' => $issued]], $body);
    }

    /**
     * Rejects invalid mailbox input before calling the bus
     */
    public function testRefusesAnInvalidMailboxWithoutDispatch(): void
    {
        $bus = $this->createMock(CommandBus::class);
        $bus->expects(self::never())->method('execute');
        $this->expectException(SafeHttpFailure::class);

        new IssueInvitationAction($bus, $this->responder())->handle($this->request(UserId::generate(), 'invalid'));
    }

    /**
     * Gives the original record reference and tells the caller not to replay issuance
     */
    public function testUncertainIntakeRendersOnlyTheRecordReference(): void
    {
        $issued = null;
        $bus = $this->createMock(CommandBus::class);
        $bus->expects(self::once())->method('execute')->willReturnCallback(
            static function (InvitePendingUser $command) use (&$issued): never {
                $issued = $command->getUserId()->toString();
                throw new DbalTransactionOutcomeUncertain(new RuntimeException('Internal transaction detail'));
            }
        );

        $response = new IssueInvitationAction($bus, $this->responder())->handle(
            $this->request(UserId::generate(), 'invitee@example.test')
        );

        self::assertSame(503, $response->getStatusCode());
        self::assertSame('no-store', $response->getHeaderLine('Cache-Control'));
        self::assertFalse($response->hasHeader('Retry-After'));
        self::assertNotNull($issued);
        $message = 'Intake unconfirmed. Do not retry issuance. Use the original User ID for authorized inspection.';
        self::assertSame([
            'status'  => 'error',
            'message' => $message,
            'data'    => ['user_id' => $issued]
        ], json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR));

        $operations = new ReflectionMethod(IssueInvitationAction::class, 'handle')
            ->getAttributes(OpenApiOperation::class);
        self::assertCount(1, $operations);
        $operation = $operations[0]->newInstance();
        self::assertSame('Exact same HTTPS Origin required', $operation->origin());

        $responses = new ReflectionMethod($operation->responder(), 'respond')->getAttributes(OpenApiResponse::class);
        self::assertCount(1, $responses);
        self::assertSame([503 => [
            'type'                 => 'object',
            'required'             => ['user_id'],
            'properties'           => ['user_id' => OpenApiOperation::UUID],
            'additionalProperties' => false
        ]], $responses[0]->newInstance()->failureData());
    }

    /**
     * Creates the responder with real in-memory PSR-7 responses
     */
    private function responder(): InvitationResponder
    {
        $factory = new JSendResponseFactory(new ResponseFactory(), new StreamFactory());

        return new InvitationResponder(new AccountResponder($factory), $factory);
    }

    /**
     * Supplies the trusted principal and validated body attributes consumed by the Action
     */
    private function request(UserId $actor, string $email): ServerRequestInterface
    {
        return new ServerRequestFactory()->createServerRequest('POST', '/api/v1/invitations')
            ->withAttribute(AccountInput::class, ['email' => $email])
            ->withAttribute(AccountPrincipal::class, new AccountPrincipal($actor, RefreshSessionId::generate(), [
                'user_id'     => $actor->toString(),
                'email'       => 'inviter@example.test',
                'roles'       => [],
                'permissions' => ['INVITE_USERS']
            ]));
    }
}
