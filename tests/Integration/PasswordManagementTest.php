<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Adapter\Http\Account\AccountCookies;
use App\Adapter\Mail\Account\PasswordResetMail;
use App\Adapter\Persistence\Account\AccountDatabase;
use App\Adapter\Persistence\Account\AccountSettings;
use App\Adapter\Persistence\Account\SodiumInvitationCipher;
use App\Adapter\Persistence\Account\SqliteActivationGrants;
use App\Adapter\Persistence\Account\SqliteLoginThrottle;
use App\Adapter\Persistence\Account\SqlitePasswordResetGrants;
use App\Adapter\Persistence\Account\SqliteUsers;
use App\Application\Account\InviteFirstAdmin;
use Doctrine\DBAL\Connection;
use Fight\AccessControl\Application\AccessControl\CredentialDelivery\Service\CredentialDeliveryOutcome;
use Fight\AccessControl\Application\AccessControl\CredentialDelivery\Service\CredentialDeliveryProvider;
use Fight\AccessControl\Application\AccessControl\PasswordResetGrant\CommandHandler\DeliverPasswordResetHandler;
use Fight\AccessControl\Application\AccessControl\User\Authentication\UserAuthentication;
use Fight\AccessControl\Domain\AccessControl\PasswordResetGrant\PasswordResetDeliveryId;
use Fight\Common\Application\Messaging\Command\CommandHandler;
use Fight\Common\Application\Service\Container;
use Fight\Common\Domain\Value\Internet\EmailAddress;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ServerRequestInterface;
use RuntimeException;
use Slim\App;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Psr7\Factory\StreamFactory;

/**
 * Class PasswordManagementTest
 */
final class PasswordManagementTest extends TestCase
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
    }

    /**
     * Exercises real HTTP admission, committed mail, one-time recovery and session retirement on SQLite
     */
    public function testPasswordOperationsRetireAuthorityOnlyOnSuccess(): void
    {
        [$app, $container] = $this->application();
        $email = EmailAddress::fromString('recovery-fixture@example.test');
        $old = bin2hex(random_bytes(24));
        $new = bin2hex(random_bytes(24));
        $changed = bin2hex(random_bytes(24));
        $container->get(InviteFirstAdmin::class)->invite($email);
        $user = $container->get(SqliteUsers::class)->getByEmail($email);
        self::assertNotNull($user);
        $userId = $user->getId();
        $grant = $container->get(SqliteActivationGrants::class)->getLatestByUserId($userId);
        $material = $grant?->getDelivery()->getEncryptedMaterial();
        self::assertNotNull($material);
        $authentication = $container->get(UserAuthentication::class);
        $first = $authentication->activate($userId, $container->get(SodiumInvitationCipher::class)->decrypt($material), $old);
        $second = $authentication->login($email->canonical(), $old);
        $bearer = 'Bearer '.$second->getAccessToken()->toString();
        /** @var Connection $connection */
        $connection = $container->get('account.connection');
        $link = '';
        $container->set(PasswordResetMail::class, static function (Container $c) use ($connection, &$link): PasswordResetMail {
            return new PasswordResetMail(
                $c->get(SqlitePasswordResetGrants::class),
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
        $complete = $this->mutation($app, 'password-reset/complete', $fields);
        self::assertSame(403, $app->handle($complete->withoutHeader('Origin'))->getStatusCode());
        self::assertSame(0, $connection->fetchOne('SELECT count(*) FROM account_refresh_session WHERE revoked = 1'));
        self::assertSame(200, $app->handle($complete)->getStatusCode());
        self::assertSame(2, $connection->fetchOne('SELECT count(*) FROM account_refresh_session WHERE revoked = 1'));
        $refresh = $this->mutation($app, 'refresh', []);
        $refresh = $refresh->withHeader('Cookie', $refresh->getHeaderLine('Cookie').'; '
            .AccountCookies::REFRESH.'='.$first->getRefreshCredential()->toString());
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
        self::assertSame(200, $app->handle($change)->getStatusCode());
        self::assertSame(3, $connection->fetchOne('SELECT count(*) FROM account_refresh_session WHERE revoked = 1'));
        self::assertTrue($container->get(SqlitePasswordResetGrants::class)->getLatestByUserId($userId)?->isRevoked());
        self::assertNotNull($authentication->login($email->canonical(), $changed)->getRefreshSessionId());
    }

    /**
     * Acknowledges a delivery dispatch failure only after the grant has committed
     */
    #[DataProvider('resetFailureCases')]
    public function testResetRequestSeparatesDeliveryFailureFromStorageFailure(bool $storageFailure): void
    {
        [$app, $container] = $this->application();
        $email = EmailAddress::fromString('reset-failure-fixture@example.test');
        $container->get(InviteFirstAdmin::class)->invite($email);
        $user = $container->get(SqliteUsers::class)->getByEmail($email);
        self::assertNotNull($user);
        $userId = $user->getId();
        $activation = $container->get(SqliteActivationGrants::class)->getLatestByUserId($userId);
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
            $connection = $container->get('account.connection');
            $connection->executeStatement(
                "CREATE TEMP TRIGGER fail_grant_write BEFORE INSERT ON account_password_reset "
                ."BEGIN SELECT RAISE(ABORT, 'Synthetic grant storage failure'); END"
            );
        }

        $unknown = $app->handle($this->mutation($app, 'password-reset', ['email' => 'not-enrolled@example.test']));
        self::assertSame(200, $unknown->getStatusCode());
        $accepted = $app->handle($this->mutation($app, 'password-reset', ['email' => $email->canonical()]));
        $readBack = new AccountDatabase($this->directory.'/account.sqlite')->open();
        try {
            $grant = new SqlitePasswordResetGrants($readBack)->getLatestByUserId($userId);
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
        $path = $this->directory.'/account.sqlite';
        new AccountDatabase($path)->prepare(dirname(__DIR__, 2).'/migrations/001-account-sessions.sql');
        AccountSettings::prepare($this->directory, self::ORIGIN);
        SqliteLoginThrottle::prepare($this->directory.'/admission.sqlite');
        $app = require dirname(__DIR__, 2).'/bootstrap/app.php';
        $container = $app->getContainer();
        self::assertInstanceOf(Container::class, $container);
        $container['account.private_dir'] = $this->directory;
        $container['account.database_url'] = 'sqlite:///'.$path;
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
