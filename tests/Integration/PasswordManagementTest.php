<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Adapter\Http\Account\AccountCookies;
use App\Adapter\Mail\Account\PasswordResetMail;
use App\Adapter\Persistence\Account\AccountDatabase;
use App\Adapter\Persistence\Account\AccountSettings;
use App\Adapter\Persistence\Account\PostgresActivationGrants;
use App\Adapter\Persistence\Account\PostgresPasswordResetGrants;
use App\Adapter\Persistence\Account\PostgresUsers;
use App\Adapter\Persistence\Account\SodiumInvitationCipher;
use Doctrine\DBAL\Connection;
use Fight\AccessControl\Application\AccessControl\CredentialDelivery\Service\CredentialDeliveryOutcome;
use Fight\AccessControl\Application\AccessControl\CredentialDelivery\Service\CredentialDeliveryProvider;
use Fight\AccessControl\Application\AccessControl\PasswordResetGrant\CommandHandler\DeliverPasswordResetHandler;
use Fight\AccessControl\Application\AccessControl\User\Authentication\UserAuthentication;
use Fight\AccessControl\Domain\AccessControl\Audit\AuditEvidence;
use Fight\AccessControl\Domain\AccessControl\Bootstrap\Command\BootstrapSuperAdmin;
use Fight\AccessControl\Domain\AccessControl\PasswordResetGrant\PasswordResetDeliveryId;
use Fight\AccessControl\Domain\AccessControl\User\Event\PasswordChanged;
use Fight\AccessControl\Domain\AccessControl\User\Event\PasswordResetCompleted;
use Fight\AccessControl\Domain\AccessControl\User\Event\UserActivated;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\Common\Application\Messaging\Command\CommandHandler;
use Fight\Common\Application\Messaging\Command\SynchronousCommandBus;
use Fight\Common\Application\Service\Container;
use Fight\Common\Domain\Utility\ClassName;
use Fight\Common\Domain\Value\Internet\EmailAddress;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Http\Message\ServerRequestInterface;
use RuntimeException;
use Slim\App;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Psr7\Factory\StreamFactory;

/**
 * Class PasswordManagementTest
 */
final class PasswordManagementTest extends PostgresTestCase
{
    private const string ORIGIN = 'https://passwords.example.test';
    private string $directory;

    /**
     * @inheritDoc
     */
    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/slim-password-test-'.bin2hex(random_bytes(16));
        mkdir($this->directory, 0700);
    }

    /**
     * @inheritDoc
     */
    protected function tearDown(): void
    {
        foreach (glob($this->directory.'/*') ?: [] as $file) {
            unlink($file);
        }

        rmdir($this->directory);
        parent::tearDown();
    }

    /**
     * Exercises real HTTP admission, committed mail, one-time recovery and session retirement on PostgreSQL
     */
    public function testPasswordOperationsRetireAuthorityOnlyOnSuccess(): void
    {
        [$app, $container] = $this->application();
        $email = EmailAddress::fromString('recovery-fixture@example.test');
        $old = bin2hex(random_bytes(24));
        $new = bin2hex(random_bytes(24));
        $changed = bin2hex(random_bytes(24));
        self::inviteFixture($container, $email);
        $user = $container->get(PostgresUsers::class)->getByEmail($email);
        self::assertNotNull($user);
        $userId = $user->getId();
        $grant = $container->get(PostgresActivationGrants::class)->getLatestByUserId($userId);
        $material = $grant?->getDelivery()->getEncryptedMaterial();
        self::assertNotNull($material);
        /** @var Connection $connection */
        $connection = $container->get(Connection::class);
        $events = [];
        foreach ([UserActivated::class, PasswordResetCompleted::class, PasswordChanged::class] as $event) {
            $container->get('messaging.event.dispatcher')->addHandler(
                ClassName::underscore($event),
                static function () use (&$events, $connection, $event): void {
                    $events[] = [$event, $connection->isTransactionActive()];
                }
            );
        }
        $activation = $this->mutation($app, 'activate', [
            'user_id'               => $userId->toString(),
            'credential'            => $container->get(SodiumInvitationCipher::class)->decrypt($material),
            'password'              => $old,
            'password_confirmation' => $old
        ]);
        $this->assertAuditFailureRollsBack($app, $activation, $connection);
        self::assertSame([], $events);
        $activated = $app->handle($activation);
        self::assertSame(200, $activated->getStatusCode());
        $refreshCookie = array_find(
            $activated->getHeader('Set-Cookie'),
            static fn (string $cookie): bool => str_starts_with($cookie, AccountCookies::REFRESH.'=')
        );
        self::assertTrue(is_string($refreshCookie), 'Activation must return a refresh cookie.');
        $authentication = $container->get(UserAuthentication::class);
        $second = $authentication->login($email->canonical(), $old);
        $bearer = 'Bearer '.$second->getAccessToken()->toString();
        $link = '';
        $container->set(PasswordResetMail::class, static function (Container $c) use ($connection, &$link): PasswordResetMail {
            return new PasswordResetMail(
                $c->get(PostgresPasswordResetGrants::class),
                self::ORIGIN,
                static function (PasswordResetDeliveryId $id, string $recipient, string $url) use ($connection, &$link): bool {
                    if ($connection->isTransactionActive()) {
                        return false;
                    }

                    $link = $url;

                    return true;
                }
            );
        });
        $request = $this->mutation($app, 'password-reset', ['email' => $email->canonical()]);
        $unknown = $this->mutation($app, 'password-reset', ['email' => 'not-enrolled@example.test']);
        self::assertSame(403, $app->handle($request->withoutHeader('X-CSRF-Proof'))->getStatusCode());
        $unknownResponse = $app->handle($unknown);
        self::assertSame(200, $unknownResponse->getStatusCode());
        self::assertSame('', $link);
        $request->getBody()->rewind();
        $accepted = $app->handle($request);
        self::assertSame(200, $accepted->getStatusCode());
        self::assertSame((string) $unknownResponse->getBody(), (string) $accepted->getBody());
        self::assertTrue(str_starts_with($link, self::ORIGIN.'/reset-password/complete#'), 'Local fragment link was captured');
        $fragment = parse_url($link, PHP_URL_FRAGMENT);
        self::assertIsString($fragment);
        parse_str($fragment, $fields);
        $fields += ['password' => $new, 'password_confirmation' => $new];
        $rejected = $app->handle($this->mutation($app, 'password-reset/complete', array_replace(
            $fields,
            ['password_confirmation' => 'synthetic mismatched password']
        )));
        self::assertSame(400, $rejected->getStatusCode());
        self::assertSame(
            ['status' => 'fail', 'data' => ['message' => 'Invalid input.']],
            json_decode((string) $rejected->getBody(), true, flags: JSON_THROW_ON_ERROR)
        );
        $complete = $this->mutation($app, 'password-reset/complete', $fields);
        self::assertSame(403, $app->handle($complete->withoutHeader('Origin'))->getStatusCode());
        self::assertSame(0, $connection->fetchOne('SELECT count(*) FROM account_refresh_session WHERE revoked = 1'));
        $this->assertAuditFailureRollsBack($app, $complete, $connection);
        self::assertSame([[UserActivated::class, false]], $events);
        self::assertSame(200, $app->handle($complete)->getStatusCode());
        self::assertSame(2, $connection->fetchOne('SELECT count(*) FROM account_refresh_session WHERE revoked = 1'));
        $refresh = $this->mutation($app, 'refresh', []);
        $refresh = $refresh->withHeader(
            'Cookie',
            $refresh->getHeaderLine('Cookie').'; '.explode(';', $refreshCookie, 2)[0]
        );
        self::assertSame(401, $app->handle($refresh)->getStatusCode());
        $complete->getBody()->rewind();
        self::assertSame(401, $app->handle($complete)->getStatusCode());

        $change = $this->mutation($app, 'password/change', [
            'current_password' => $new, 'password' => $changed, 'password_confirmation' => $changed
        ])->withoutHeader('X-CSRF-Proof');
        self::assertSame(401, $app->handle($change->withHeader('Authorization', $bearer))->getStatusCode());
        $change->getBody()->rewind();
        $login = $authentication->login($email->canonical(), $new);
        $change = $change->withHeader('Authorization', 'Bearer '.$login->getAccessToken()->toString());
        self::assertSame(403, $app->handle($change->withoutHeader('Origin'))->getStatusCode());
        self::assertSame(2, $connection->fetchOne('SELECT count(*) FROM account_refresh_session WHERE revoked = 1'));
        $request->getBody()->rewind();
        $pending = $app->handle($request);
        self::assertSame(200, $pending->getStatusCode());
        $this->assertAuditFailureRollsBack($app, $change, $connection);
        self::assertSame([[UserActivated::class, false], [PasswordResetCompleted::class, false]], $events);
        self::assertSame(200, $app->handle($change)->getStatusCode());
        self::assertSame(3, $connection->fetchOne('SELECT count(*) FROM account_refresh_session WHERE revoked = 1'));
        self::assertTrue($container->get(PostgresPasswordResetGrants::class)->getLatestByUserId($userId)?->isRevoked());
        self::assertNotNull($authentication->login($email->canonical(), $changed)->getRefreshSessionId());
        self::assertSame([
            [UserActivated::class, false], [PasswordResetCompleted::class, false], [PasswordChanged::class, false]
        ], $events);

        $rows = $connection->fetchAllKeyValue("SELECT evidence->>'action', evidence FROM account_audit");
        self::assertSame(3, $connection->fetchOne('SELECT count(*) FROM account_audit'));
        $actorKinds = [
            'user.activated'                => 'anonymous',
            'user.password_reset_completed' => 'anonymous',
            'user.password_changed'         => 'user'
        ];
        foreach ($actorKinds as $action => $actorKind) {
            self::assertArrayHasKey($action, $rows);
            $fact = json_decode($rows[$action], true, flags: JSON_THROW_ON_ERROR);
            self::assertEquals($fact, AuditEvidence::fromArray($fact)->toArray());
            self::assertEquals(['kind' => 'user', 'id' => $userId->toString()], $fact['subject']);
            self::assertSame($actorKind, $fact['actor']['kind']);
            if ($actorKind === 'anonymous') {
                self::assertNotSame($userId->toString(), $fact['actor']['id']);
            } else {
                self::assertSame($userId->toString(), $fact['actor']['id']);
            }
        }
    }

    /**
     * Rejects only new audit inserts and compares all affected row families without printing private values
     */
    private function assertAuditFailureRollsBack(
        App $app,
        ServerRequestInterface $request,
        Connection $connection
    ): void {
        $state = static fn (): array => array_map(
            static fn (string $table): array => $connection->fetchAllAssociative('SELECT * FROM '.$table.' ORDER BY 1'),
            [
                'account_user', 'account_refresh_session', 'account_activation_grant',
                'account_password_reset', 'account_audit'
            ]
        );
        $before = $state();
        $admission = $connection->fetchOne('SELECT count(*) FROM attempt');
        $connection->executeStatement(
            'ALTER TABLE account_audit ADD CONSTRAINT audit_fixture_failure CHECK (false) NOT VALID'
        );
        $failure = $app->handle($request);
        self::assertSame(500, $failure->getStatusCode());
        self::assertSame('Internal server error.', json_decode((string) $failure->getBody(), true)['message']);
        self::assertSame([], $failure->getHeader('Set-Cookie'));
        self::assertTrue($before === $state(), 'Audit failure must not change persisted account or audit rows.');
        self::assertSame($admission + 1, $connection->fetchOne('SELECT count(*) FROM attempt'));
        $connection->executeStatement('ALTER TABLE account_audit DROP CONSTRAINT audit_fixture_failure');
        $request->getBody()->rewind();
    }

    /**
     * Prepares the account used by the password journey without delivering mail
     */
    private static function inviteFixture(Container $container, EmailAddress $email): void
    {
        $container->get(SynchronousCommandBus::class)->execute(new BootstrapSuperAdmin(
            $container->get('account.bootstrap.system_id'),
            UserId::generate(),
            $email
        ));
    }

    /**
     * Acknowledges a delivery dispatch failure only after the grant has committed
     */
    #[DataProvider('resetFailureCases')]
    public function testResetRequestSeparatesDeliveryFailureFromStorageFailure(bool $storageFailure): void
    {
        [$app, $container] = $this->application();
        $email = EmailAddress::fromString('reset-failure-fixture@example.test');
        self::inviteFixture($container, $email);
        $user = $container->get(PostgresUsers::class)->getByEmail($email);
        self::assertNotNull($user);
        $userId = $user->getId();
        $activation = $container->get(PostgresActivationGrants::class)->getLatestByUserId($userId);
        $material = $activation?->getDelivery()->getEncryptedMaterial();
        self::assertNotNull($material);
        $container->get(UserAuthentication::class)->activate(
            $userId, $container->get(SodiumInvitationCipher::class)->decrypt($material), bin2hex(random_bytes(24))
        );

        $delivery = $this->createMock(CommandHandler::class);
        $delivery->expects($storageFailure ? self::never() : self::once())->method('handle')
            ->willThrowException(new RuntimeException('Synthetic delivery dispatch failure'));
        $container->set(DeliverPasswordResetHandler::class, static fn (): CommandHandler => $delivery);
        if ($storageFailure) {
            /** @var Connection $connection */
            $connection = $container->get(Connection::class);
            $connection->executeStatement(
                'ALTER TABLE account_password_reset ADD CHECK (FALSE)'
            );
        }

        $unknown = $app->handle($this->mutation($app, 'password-reset', ['email' => 'not-enrolled@example.test']));
        self::assertSame(200, $unknown->getStatusCode());
        $accepted = $app->handle($this->mutation($app, 'password-reset', ['email' => $email->canonical()]));
        $readBack = $container->get(AccountDatabase::class)->open();
        try {
            $grant = new PostgresPasswordResetGrants($readBack)->getLatestByUserId($userId);
        } finally {
            $readBack->close();
        }
        if ($storageFailure) {
            self::assertSame(500, $accepted->getStatusCode());
            self::assertNull($grant);

            return;
        }

        self::assertTrue($grant?->isIssued());
        self::assertTrue($grant->getDelivery()->isPristine());
        self::assertSame(200, $accepted->getStatusCode());
        self::assertSame((string) $unknown->getBody(), (string) $accepted->getBody());
        self::assertSame(['status' => 'success', 'data' => ['accepted' => true]], json_decode(
            (string) $accepted->getBody(), true, flags: JSON_THROW_ON_ERROR
        ));
    }

    /**
     * Supplies one failure on each side of the issuance commit
     *
     * @return iterable<string, array{bool}>
     */
    public static function resetFailureCases(): iterable
    {
        yield 'delivery dispatch' => [false];
        yield 'grant storage' => [true];
    }

    /**
     * Prepares a disposable account with the real command bus, isolating only invitation delivery
     *
     * @return array{App, Container}
     */
    private function application(): array
    {
        $database = $this->postgres();
        AccountSettings::prepare($this->directory, self::ORIGIN);
        $app = require dirname(__DIR__, 2).'/bootstrap/app.php';
        $container = $app->getContainer();
        self::assertInstanceOf(Container::class, $container);
        $container['account.private_dir'] = $this->directory;
        $container->set(AccountDatabase::class, static fn (): AccountDatabase => $database);
        $invitation = $this->createStub(CredentialDeliveryProvider::class);
        $invitation->method('deliver')->willReturn(CredentialDeliveryOutcome::RETRYABLE_FAILURE);
        $container->set(CredentialDeliveryProvider::class, static fn (): CredentialDeliveryProvider => $invitation);

        return [$app, $container];
    }

    /**
     * Creates one ordinary browser-profile request with a fresh proof
     *
     * @param array<string, mixed> $input
     */
    private function mutation(App $app, string $operation, #[\SensitiveParameter] array $input): ServerRequestInterface
    {
        $requests = new ServerRequestFactory();
        $endpoint = self::ORIGIN.'/api/v1/auth/';
        $server = ['HTTPS' => 'on'];
        $csrf = $app->handle($requests->createServerRequest('GET', $endpoint.'csrf', $server));
        $cookie = explode(';', $csrf->getHeaderLine('Set-Cookie'))[0];
        $proof = json_decode((string) $csrf->getBody(), true, flags: JSON_THROW_ON_ERROR)['data']['proof'];
        $json = json_encode((object) $input, JSON_THROW_ON_ERROR);

        return $requests->createServerRequest('POST', $endpoint.$operation, $server)
            ->withHeader('Origin', self::ORIGIN)->withHeader('X-CSRF-Proof', $proof)
            ->withHeader('Cookie', $cookie)->withHeader('Content-Type', 'application/json')
            ->withBody(new StreamFactory()->createStream($json));
    }
}
