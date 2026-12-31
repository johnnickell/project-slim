<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Adapter\Mail\Account\InvitationMail;
use App\Adapter\Persistence\Account\AccountDatabase;
use App\Adapter\Persistence\Account\AccountSettings;
use App\Adapter\Persistence\Account\CapturedInvitationMail;
use App\Adapter\Persistence\Account\SodiumInvitationCipher;
use App\Adapter\Persistence\Account\PostgresAccountUnitOfWork;
use App\Adapter\Persistence\Account\PostgresActivationGrants;
use DateTimeImmutable;
use Fight\AccessControl\Application\AccessControl\ActivationGrant\CommandHandler\DeliverUserInvitationHandler;
use Fight\AccessControl\Application\AccessControl\CredentialDelivery\Service\CredentialDeliveryInvocation;
use Fight\AccessControl\Application\AccessControl\CredentialDelivery\Service\CredentialDeliveryOutcome;
use Fight\AccessControl\Application\AccessControl\CredentialDelivery\Service\CredentialDeliveryProvider;
use Fight\AccessControl\Application\AccessControl\Timing\Service\Clock;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\ActivationCredential;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\ActivationGrant;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\ActivationOrigin;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\Command\DeliverUserInvitation;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\Command\ResendInvitationDelivery;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\Command\RetryInvitationDelivery;
use Fight\AccessControl\Domain\AccessControl\Audit\SystemId;
use Fight\AccessControl\Domain\AccessControl\Bootstrap\Command\BootstrapSuperAdmin;
use Fight\AccessControl\Domain\AccessControl\CredentialDelivery\CredentialDeliveryStatus;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\Common\Adapter\Messaging\Command\Sync\Routing\ServiceAwareCommandRouter;
use Fight\Common\Adapter\Messaging\Command\Sync\RoutingCommandBus;
use Fight\Common\Adapter\Messaging\Event\Sync\ServiceAwareEventDispatcher;
use Fight\Common\Application\Error\Exception\StateConflict;
use Fight\Common\Application\Messaging\Command\SynchronousCommandBus;
use Fight\Common\Application\Service\Container;
use Fight\Common\Domain\Value\Internet\EmailAddress;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Class PostgresInvitationDeliveryTest
 */
final class PostgresInvitationDeliveryTest extends PostgresTestCase
{
    private string $directory;

    /**
     * @inheritDoc
     */
    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/slim-invitations-'.bin2hex(random_bytes(16));
        mkdir($this->directory, 0700);
    }

    /**
     * @inheritDoc
     */
    protected function tearDown(): void
    {
        foreach (glob($this->directory.'/mail/*') ?: [] as $file) {
            unlink($file);
        }

        if (is_dir($this->directory.'/mail')) {
            rmdir($this->directory.'/mail');
        }
        foreach (glob($this->directory.'/*') ?: [] as $file) {
            unlink($file);
        }

        rmdir($this->directory);
        parent::tearDown();
    }

    /**
     * Replaces only a still-valid marked generation after a recorded permanent delivery failure
     */
    #[DataProvider('bootstrapLifetimes')]
    public function testBootstrapResendUsesExactGenerationAndLiveTime(bool $expired): void
    {
        $database = $this->postgres();
        $container = require dirname(__DIR__, 2).'/config/services.php';
        $container['account.private_dir'] = $this->directory;
        $container->set(AccountDatabase::class, static fn (): AccountDatabase => $database);
        AccountSettings::prepare($this->directory, 'https://preview.example.test');
        $clock = $this->createStub(Clock::class);
        $clock->method('now')->willReturn(new DateTimeImmutable($expired ? '-8 days' : 'now'));
        $container->set(Clock::class, static fn (): Clock => $clock);
        $provider = $this->createStub(CredentialDeliveryProvider::class);
        $provider->method('deliver')->willReturnOnConsecutiveCalls(
            CredentialDeliveryOutcome::RETRYABLE_FAILURE,
            CredentialDeliveryOutcome::PERMANENT_FAILURE
        );
        $container->set(CredentialDeliveryProvider::class, static fn (): CredentialDeliveryProvider => $provider);
        $user = UserId::generate();
        $actor = $container->get('account.bootstrap.system_id');
        $bus = $container->get(SynchronousCommandBus::class);
        $email = EmailAddress::fromString('first-admin@example.test');
        $bus->execute(new BootstrapSuperAdmin($actor, $user, $email));

        $grants = $container->get(PostgresActivationGrants::class);
        $initial = $grants->getLatestByUserId($user);
        self::assertNotNull($initial);
        $delivery = $initial->getDelivery()->getId();
        $bus->execute(new DeliverUserInvitation($actor, $user, $delivery));
        $retry = $grants->getByDeliveryId($delivery);
        self::assertSame(CredentialDeliveryStatus::RETRY_PENDING, $retry?->getDelivery()->getStatus());
        $bus->execute(new RetryInvitationDelivery($actor, $user, $delivery));
        $pending = $grants->getByDeliveryId($delivery);
        self::assertSame(CredentialDeliveryStatus::PENDING, $pending?->getDelivery()->getStatus());
        $bus->execute(new DeliverUserInvitation($actor, $user, $delivery));
        $failed = $grants->getByDeliveryId($delivery);
        self::assertSame(CredentialDeliveryStatus::PERMANENT_FAILURE, $failed?->getDelivery()->getStatus());

        try {
            $bus->execute(new ResendInvitationDelivery($actor, $user));
            self::fail('Bootstrap recovery must name the original delivery generation.');
        } catch (StateConflict) {
            self::assertEquals($failed, $grants->getLatestByUserId($user));
        }

        try {
            $bus->execute(new ResendInvitationDelivery($actor, $user, $delivery));
            self::assertFalse($expired, 'The live PostgreSQL clock must refuse an expired replacement.');
        } catch (StateConflict) {
            self::assertTrue($expired);
            self::assertEquals($failed, $grants->getLatestByUserId($user));

            return;
        }

        $replacement = $grants->getLatestByUserId($user);
        self::assertNotNull($replacement);
        self::assertTrue($replacement->isBootstrap());
        self::assertFalse($delivery->equals($replacement->getDelivery()->getId()));
        self::assertTrue($grants->getByDeliveryId($delivery)?->isRevoked());
        self::assertSame($email->canonical(), $replacement->getDelivery()->getEmail()->canonical());
        self::assertEquals($clock->now()->modify('+7 days'), $replacement->getExpiresAt());
    }

    /**
     * Supplies valid authority and authority expired at the database write boundary
     *
     * @return iterable<string, array{bool}>
     */
    public static function bootstrapLifetimes(): iterable
    {
        yield 'valid at both clocks' => [false];
        yield 'expired at PostgreSQL write' => [true];
    }

    /**
     * Recovers delivery after a provider failure without generating another activation grant
     */
    public function testDeliveryFailureLeavesOneRecoverableInvitation(): void
    {
        $database = $this->postgres();
        $connection = $database->open();
        $unit = new PostgresAccountUnitOfWork($connection);
        $grants = new PostgresActivationGrants($connection);
        $cipher = new SodiumInvitationCipher(random_bytes(32));
        $clock = new class(new DateTimeImmutable('2030-01-02T12:00:00.011223+04:00')) implements Clock {
            public function __construct(public DateTimeImmutable $at)
            {
            }

            public function now(): DateTimeImmutable
            {
                return $this->at;
            }
        };
        $secret = bin2hex(random_bytes(32));
        $grant = ActivationGrant::issue(
            ActivationOrigin::PRIVATE_INVITATION,
            UserId::generate(),
            ActivationCredential::fromString($secret),
            $clock->now(),
            $clock->now()->modify('+7 days'),
            EmailAddress::fromString('first-admin@example.test'),
            $cipher->encrypt($secret)
        );
        self::assertTrue($unit->commitTransactional(static fn (): bool => $grants->add($grant)));
        $delivery = $grant->getDelivery()->getId();

        $mail = $this->directory.'/mail';
        mkdir($mail, 0755);
        chmod($mail, 0755);
        $sink = new CapturedInvitationMail($mail);
        $provider = new InvitationMail($grants, 'https://preview.example.test', $sink->send(...));
        $container = new Container();
        $container->set(DeliverUserInvitationHandler::class, static fn () => new DeliverUserInvitationHandler(
            $grants,
            $unit,
            $cipher,
            $provider,
            $clock,
            new ServiceAwareEventDispatcher($container)
        ));
        $router = new ServiceAwareCommandRouter($container);
        $router->registerHandler(DeliverUserInvitation::class, DeliverUserInvitationHandler::class);
        $bus = new RoutingCommandBus($router);
        $command = new DeliverUserInvitation(SystemId::generate(), $grant->getUserId(), $delivery);

        $bus->execute($command);
        self::assertSame([], glob($mail.'/*.eml'));
        $reader = new PostgresActivationGrants($database->open());
        $retry = $reader->getByDeliveryId($delivery);
        self::assertSame(CredentialDeliveryStatus::RETRY_PENDING, $retry?->getDelivery()->getStatus());
        self::assertTrue($retry?->getDelivery()->hasRecoverableMaterial());

        chmod($mail, 0700);
        clearstatcache(true, $mail);
        $clock->at = $clock->now()->modify('+1 hour');
        $due = $reader->findDue($clock->now(), 1);
        self::assertCount(1, $due);
        self::assertTrue($delivery->equals($due[0]->getDeliveryId()));
        $bus->execute($command);

        $delivered = $reader->getLatestByUserId($grant->getUserId());
        self::assertSame(CredentialDeliveryStatus::DELIVERED, $delivered?->getDelivery()->getStatus());
        self::assertTrue($grant->getId()->equals($delivered->getId()));
        self::assertFalse($delivered->getDelivery()->hasRecoverableMaterial());
        $messages = glob($mail.'/*.eml');
        self::assertIsArray($messages);
        self::assertCount(1, $messages);
        $body = file_get_contents($messages[0]);
        self::assertTrue(is_string($body) && str_contains($body, 'https://preview.example.test/activate#user_id='));
        self::assertTrue(str_contains($body, '&credential='.$secret));
        self::assertSame(0600, fileperms($messages[0]) & 0777);

        // Simulate the provider being called again after its result was lost, not a new invitation.
        $retryInvocation = new CredentialDeliveryInvocation(
            'activation', $delivery->toString(), $grant->getDelivery()->getEmail(), $secret, ActivationOrigin::PRIVATE_INVITATION
        );
        self::assertSame(CredentialDeliveryOutcome::DELIVERED, $provider->deliver($retryInvocation));
        self::assertSame($messages, glob($mail.'/*.eml'));
        file_put_contents($messages[0], 'unrelated captured message');
        self::assertSame(CredentialDeliveryOutcome::RETRYABLE_FAILURE, $provider->deliver($retryInvocation));
        self::assertSame('unrelated captured message', file_get_contents($messages[0]));

        self::assertFalse($unit->commitTransactional(static fn () => $grants->replace(
            $grant,
            $grant->consume($clock->now())
        )));
        self::assertTrue($unit->commitTransactional(static fn () => $grants->replace(
            $delivered,
            $delivered->consume($clock->now())
        )));
        self::assertTrue($reader->getById($grant->getId())?->isConsumed());
    }
}
