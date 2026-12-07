<?php

declare(strict_types=1);

namespace Tests\Unit\Adapter\Persistence;

use App\Adapter\Mail\Account\InvitationMail;
use App\Adapter\Mail\Account\PasswordResetMail;
use App\Adapter\Persistence\Account\CapturedInvitationMail;
use App\Adapter\Persistence\Account\PrivateFilePublication;
use DateTimeImmutable;
use Fight\AccessControl\Application\AccessControl\CredentialDelivery\Service\CredentialDeliveryInvocation;
use Fight\AccessControl\Application\AccessControl\CredentialDelivery\Service\CredentialDeliveryOutcome;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\ActivationCredential;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\ActivationGrant;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\ActivationGrantRepository;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\ActivationOrigin;
use Fight\AccessControl\Domain\AccessControl\PasswordResetGrant\PasswordResetCredential;
use Fight\AccessControl\Domain\AccessControl\PasswordResetGrant\PasswordResetGrant;
use Fight\AccessControl\Domain\AccessControl\PasswordResetGrant\PasswordResetGrantRepository;
use Fight\AccessControl\Domain\AccessControl\User\RecoveryAuthority;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\Common\Domain\Value\Internet\EmailAddress;
use org\bovigo\vfs\vfsStream;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Class CapturedInvitationMailTest
 */
final class CapturedInvitationMailTest extends TestCase
{
    /**
     * Rejects unsupported deliveries before looking up invitation authority
     */
    public function testOnlyPrivateInvitationsAreSupported(): void
    {
        $grants = $this->createMock(ActivationGrantRepository::class);
        $grants->expects(self::never())->method('getByDeliveryId');
        $mail = new InvitationMail($grants, 'https://preview.example.test', static fn (): never => self::fail('Unexpected send.'));
        $invocation = new CredentialDeliveryInvocation(
            'password_reset', 'unused', EmailAddress::fromString('recipient@example.test'), 'synthetic', null
        );

        self::assertSame(CredentialDeliveryOutcome::PERMANENT_FAILURE, $mail->deliver($invocation));
    }

    /**
     * Refuses to format or write mail without matching persisted invitation authority
     */
    #[DataProvider('unmatchedInvocations')]
    public function testMatchingAuthorityIsRequired(string $state, string $address, string $credential): void
    {
        $now = new DateTimeImmutable('2030-01-01T00:00:00Z');
        $recipient = EmailAddress::fromString('recipient@example.test');
        $grant = ActivationGrant::issue(
            ActivationOrigin::PRIVATE_INVITATION,
            UserId::generate(),
            ActivationCredential::fromString(str_repeat('a', 64)),
            $now,
            $now->modify('+1 day'),
            $recipient,
            'synthetic encrypted material'
        );
        $id = $grant->getDelivery()->getId();
        $grants = $this->createMock(ActivationGrantRepository::class);
        $grants->expects(self::once())->method('getByDeliveryId')->with($id)->willReturn($state === 'missing' ? null : $grant);
        $mail = new InvitationMail($grants, 'https://preview.example.test', static fn (): never => self::fail('Unexpected send.'));
        $invocation = new CredentialDeliveryInvocation(
            'activation', $id->toString(), EmailAddress::fromString($address), $credential, ActivationOrigin::PRIVATE_INVITATION
        );

        self::assertSame(CredentialDeliveryOutcome::PERMANENT_FAILURE, $mail->deliver($invocation));
    }

    /**
     * Publishes only complete matching mail and leaves conflicting bytes untouched
     */
    #[DataProvider('captureOutcomes')]
    public function testCaptureOutcomes(string $state, CredentialDeliveryOutcome $result, bool $retained): void
    {
        $root = vfsStream::setup('checkout', $state === 'cannot create mailbox' ? 0500 : 0700);
        $directory = $root->url().'/mail';
        if ($state === 'public mailbox') {
            vfsStream::newDirectory('mail', 0755)->at($root);
        }

        $now = new DateTimeImmutable('2030-01-01T00:00:00Z');
        $recipient = EmailAddress::fromString('recipient@example.test');
        $user = UserId::fromString('1a000000-0000-4000-8000-000000000011');
        $credential = str_repeat('a', 64);
        $grant = ActivationGrant::issue(
            ActivationOrigin::PRIVATE_INVITATION,
            $user,
            ActivationCredential::fromString($credential),
            $now,
            $now->modify('+1 day'),
            $recipient,
            'synthetic encrypted material'
        );
        $id = $grant->getDelivery()->getId()->toString();
        $invocation = new CredentialDeliveryInvocation('activation', $id, $recipient, $credential, ActivationOrigin::PRIVATE_INVITATION);
        $grants = $this->createStub(ActivationGrantRepository::class);
        $grants->method('getByDeliveryId')->willReturn($grant);
        $body = "To: recipient@example.test\r\nSubject: Activate your Project Slim account\r\n"
            ."Content-Type: text/plain; charset=UTF-8\r\n\r\n"
            ."Open this link in the local preview to set your password:\r\n\r\n"
            .'https://preview.example.test/activate#user_id='.$user->toString().'&credential='.$credential."\r\n";
        $publication = new PrivateFilePublication(
            static function (string $path) use ($state): string|false {
                if ($state === 'no temporary file') {
                    return false;
                }

                self::assertSame(0700, fileperms($path) & 0777);
                $file = $path.'/.staged';
                file_put_contents($file, '');
                chmod($file, $state === 'write refused' ? 0400 : 0600);

                return $file;
            },
            static function (string $temporary, string $destination) use ($state, $body, $directory, $id): bool {
                self::assertSame($directory.'/'.$id.'.eml', $destination);
                self::assertSame($body, file_get_contents($temporary));
                if ($state !== 'link refused') {
                    file_put_contents($destination, $state === 'conflict' ? 'different completed bytes' : $body);
                }

                // This models the observed publication outcome, not atomicity or native links.
                return $state === 'new';
            },
            static fn (): string => $directory
        );
        $mail = new InvitationMail($grants, 'https://preview.example.test', new CapturedInvitationMail($directory, $publication)->send(...));

        self::assertSame($result, $mail->deliver($invocation));
        self::assertFalse(file_exists($directory.'/.staged'));
        $destination = $directory.'/'.$id.'.eml';
        if ($retained) {
            self::assertSame($state === 'conflict' ? 'different completed bytes' : $body, file_get_contents($destination));
        } else {
            self::assertFalse(file_exists($destination));
        }
    }

    /**
     * Supplies success, idempotence and safe refusal states
     *
     * @return iterable<string, array{string, CredentialDeliveryOutcome, bool}>
     */
    public static function captureOutcomes(): iterable
    {
        yield 'published' => ['new', CredentialDeliveryOutcome::DELIVERED, true];
        yield 'identical' => ['identical', CredentialDeliveryOutcome::DELIVERED, true];
        yield 'different' => ['conflict', CredentialDeliveryOutcome::RETRYABLE_FAILURE, true];
        yield 'link failure without winner' => ['link refused', CredentialDeliveryOutcome::RETRYABLE_FAILURE, false];
        yield 'write denied' => ['write refused', CredentialDeliveryOutcome::RETRYABLE_FAILURE, false];
        yield 'temp allocation denied' => ['no temporary file', CredentialDeliveryOutcome::RETRYABLE_FAILURE, false];
        yield 'public mailbox' => ['public mailbox', CredentialDeliveryOutcome::RETRYABLE_FAILURE, false];
        yield 'mkdir denied' => ['cannot create mailbox', CredentialDeliveryOutcome::RETRYABLE_FAILURE, false];
    }

    /**
     * Keeps reset links private, fragment-only and limited to matching delivery authority
     */
    #[DataProvider('resetMailOutcomes')]
    public function testResetMailRequiresMatchingAuthority(string $state, CredentialDeliveryOutcome $expected): void
    {
        $root = vfsStream::setup('reset', 0700, ['mail' => []]);
        $directory = $root->url().'/mail';
        chmod($directory, 0700);
        $at = new DateTimeImmutable('2030-01-02T12:00:00Z');
        $email = EmailAddress::fromString('reset@example.test');
        $credential = PasswordResetCredential::fromString(bin2hex(random_bytes(32)));
        $user = UserId::generate();
        $grant = PasswordResetGrant::issue(
            $user, $credential, $at, $at->modify('+1 hour'), $email, 'encrypted fixture', new RecoveryAuthority(2, 0)
        );
        $id = $grant->getDelivery()->getId()->toString();
        $invocation = new CredentialDeliveryInvocation(
            $state === 'wrong purpose' ? 'activation' : 'password_reset', $id, $email,
            $state === 'wrong credential' ? str_repeat('f', 64) : $credential->toString(),
            $state === 'wrong purpose' ? ActivationOrigin::PRIVATE_INVITATION : null
        );
        $repository = $this->createStub(PasswordResetGrantRepository::class);
        $repository->method('getByDeliveryId')->willReturn($state === 'revoked' ? $grant->revoke($at) : $grant);
        $publication = new PrivateFilePublication(
            static function (string $path): string {
                $file = $path.'/.temporary';
                file_put_contents($file, '');
                chmod($file, 0600);

                return $file;
            },
            static function (string $temp, string $destination) use ($state): bool {
                if ($state === 'capture failed') {
                    return false;
                }

                $bytes = file_get_contents($temp);

                return is_string($bytes) && file_put_contents($destination, $bytes) !== false;
            },
            static fn (): string => $directory
        );
        $mail = new PasswordResetMail($repository, 'https://preview.example.test', new CapturedInvitationMail(
            $directory, $publication
        )->send(...));
        self::assertSame($expected, $mail->deliver($invocation));
        if ($expected === CredentialDeliveryOutcome::DELIVERED) {
            $message = (string) file_get_contents($directory.'/'.$id.'.eml');
            self::assertTrue(str_contains($message, "Subject: Reset your Project Slim password\r\n"));
            $fragment = 'https://preview.example.test/reset-password/complete#user_id='.$user->toString()
                .'&credential='.$credential->toString();
            self::assertTrue(str_contains($message, $fragment), 'Captured link uses the admitted origin and fragment');
        } else {
            self::assertFalse(file_exists($directory.'/'.$id.'.eml'));
        }
    }

    /**
     * Supplies private capture and safe failure outcomes
     *
     * @return iterable<string, array{string, CredentialDeliveryOutcome}>
     */
    public static function resetMailOutcomes(): iterable
    {
        yield 'captured' => ['captured', CredentialDeliveryOutcome::DELIVERED];
        yield 'capture failed' => ['capture failed', CredentialDeliveryOutcome::RETRYABLE_FAILURE];
        yield 'wrong purpose' => ['wrong purpose', CredentialDeliveryOutcome::PERMANENT_FAILURE];
        yield 'wrong credential' => ['wrong credential', CredentialDeliveryOutcome::PERMANENT_FAILURE];
        yield 'revoked' => ['revoked', CredentialDeliveryOutcome::PERMANENT_FAILURE];
    }

    /**
     * Supplies unavailable and mismatched invocation authority
     *
     * @return iterable<string, array{string, string, string}>
     */
    public static function unmatchedInvocations(): iterable
    {
        yield 'missing grant' => ['missing', 'recipient@example.test', str_repeat('a', 64)];
        yield 'different destination' => ['present', 'different@example.test', str_repeat('a', 64)];
        yield 'invalid credential shape' => ['present', 'recipient@example.test', 'synthetic'];
        yield 'different well-formed credential' => ['present', 'recipient@example.test', str_repeat('b', 64)];
    }
}
