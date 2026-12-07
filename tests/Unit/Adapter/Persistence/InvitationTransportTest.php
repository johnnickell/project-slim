<?php

declare(strict_types=1);

namespace Tests\Unit\Adapter\Persistence;

use App\Adapter\Mail\Account\InvitationMail;
use DateTimeImmutable;
use Fight\AccessControl\Application\AccessControl\CredentialDelivery\Service\CredentialDeliveryInvocation;
use Fight\AccessControl\Application\AccessControl\CredentialDelivery\Service\CredentialDeliveryOutcome;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\ActivationCredential;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\ActivationGrant;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\ActivationGrantRepository;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\ActivationOrigin;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\Common\Application\Mail\Exception\MailException;
use Fight\Common\Application\Mail\MailService;
use Fight\Common\Application\Mail\Message\MailFactory;
use Fight\Common\Application\Mail\Message\MailMessage;
use Fight\Common\Application\Mail\Transport\MailTransport;
use Fight\Common\Domain\Value\Internet\EmailAddress;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Class InvitationTransportTest
 */
final class InvitationTransportTest extends TestCase
{
    /**
     * Requires one selected transport instead of silently dropping or redirecting an invitation
     */
    #[DataProvider('settings')]
    public function testTransportSelection(string|false $dsn, string|false $capture, ?bool $result): void
    {
        if ($result === null) {
            $this->expectExceptionMessage('Configure either private invitation capture or one SMTP mail transport.');
        }

        self::assertSame($result, InvitationMail::usesCapture($dsn, $capture));
    }

    /**
     * Supplies selected and rejected invitation delivery settings
     *
     * @return iterable<string, array{string|false, string|false, bool|null}>
     */
    public static function settings(): iterable
    {
        yield 'SMTP' => ['smtps://mail.example.test', false, false];
        yield 'explicit private capture' => [false, '/fixture/sink', true];
        yield 'unset' => [false, false, null];
        yield 'empty DSN is not unset' => ['', '/fixture/sink', null];
        yield 'conflicting settings' => ['smtp://mail.example.test', '/fixture/sink', null];
        yield 'black hole' => ['null://null', false, null];
        yield 'composite' => ['failover(smtp://mail.example.test null://null)', false, null];
    }

    /**
     * Requires a sender before attempting transport
     */
    public function testMailSenderIsRequired(): void
    {
        $mailer = new MailService($this->createStub(MailTransport::class), $this->createStub(MailFactory::class));
        $this->expectExceptionMessage('Configure a valid invitation mail sender.');
        InvitationMail::throughMailer($this->createStub(ActivationGrantRepository::class), 'https://app.example.test', $mailer, false);
    }

    /**
     * Sends only the matching persisted invitation, and does not mark transport failure delivered
     */
    #[DataProvider('sendOutcomes')]
    public function testConfiguredMailerSendsThePrivateInvitation(bool $delivered): void
    {
        $origin = 'https://app.example.test';
        $email = EmailAddress::fromString('first-admin@example.test');
        $secret = str_repeat('a', 64);
        $now = new DateTimeImmutable('2030-01-01T00:00:00Z');
        $user = UserId::generate();
        $grant = ActivationGrant::issue(
            ActivationOrigin::PRIVATE_INVITATION, $user, ActivationCredential::fromString($secret),
            $now, $now->modify('+1 day'), $email, 'synthetic encrypted material'
        );
        $id = $grant->getDelivery()->getId();
        $grants = $this->createStub(ActivationGrantRepository::class);
        $grants->method('getByDeliveryId')->willReturn($grant);
        $factory = $this->createStub(MailFactory::class);
        $factory->method('createMessage')->willReturn(new MailMessage());
        $transport = $this->createMock(MailTransport::class);
        $transport->expects(self::once())->method('send')->willReturnCallback(static function (MailMessage $message) use (
            $origin, $user, $secret, $delivered
        ): void {
            self::assertSame('Activate your Project Slim account', $message->getSubject());
            self::assertSame([['address' => 'no-reply@example.test', 'name' => null]], $message->getFrom());
            self::assertSame([['address' => 'first-admin@example.test', 'name' => null]], $message->getTo());
            self::assertStringContainsString(
                $origin.'/activate#user_id='.$user->toString().'&credential='.$secret,
                $message->getContent()[0]['content']
            );
            if (!$delivered) {
                throw new MailException('Synthetic transport refusal.');
            }
        });
        $provider = InvitationMail::throughMailer($grants, $origin, new MailService($transport, $factory), 'no-reply@example.test');
        if (!$delivered) {
            $this->expectException(MailException::class);
        }

        $invocation = new CredentialDeliveryInvocation('activation', $id->toString(), $email, $secret, ActivationOrigin::PRIVATE_INVITATION);
        self::assertSame(CredentialDeliveryOutcome::DELIVERED, $provider->deliver($invocation));
    }

    /**
     * Supplies SMTP success and transport refusal
     *
     * @return iterable<string, array{bool}>
     */
    public static function sendOutcomes(): iterable
    {
        yield 'transport accepted' => [true];
        yield 'transport refused' => [false];
    }
}
