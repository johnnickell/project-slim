<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Adapter\Http\Account\AccountCookies;
use App\Adapter\Persistence\Account\AccountDatabase;
use App\Adapter\Persistence\Account\AccountSettings;
use App\Adapter\Persistence\Account\SodiumInvitationCipher;
use App\Adapter\Persistence\Account\SqliteActivationGrants;
use App\Adapter\Persistence\Account\SqliteFirstAdminRole;
use App\Adapter\Persistence\Account\SqliteLoginThrottle;
use App\Adapter\Persistence\Account\SqliteRefreshSessions;
use App\Adapter\Persistence\Account\SqliteUsers;
use App\Application\Account\InviteFirstAdmin;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\DriverException;
use Fight\AccessControl\Application\AccessControl\RefreshSession\SessionLifecycle;
use Fight\AccessControl\Application\AccessControl\Timing\Service\Clock;
use Fight\AccessControl\Application\AccessControl\User\Authentication\UserAuthentication;
use Fight\AccessControl\Application\AccessControl\User\Security\RefreshOutcome;
use Fight\AccessControl\Domain\AccessControl\CredentialDelivery\CredentialDeliveryStatus;
use Fight\AccessControl\Domain\AccessControl\User\UserState;
use Fight\Common\Application\Error\Exception\AuthenticationRequired;
use Fight\Common\Application\Error\Exception\StateConflict;
use Fight\Common\Application\Messaging\Command\CommandBus;
use Fight\Common\Application\Service\Container;
use Fight\Common\Domain\Value\Internet\EmailAddress;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Slim\App;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Psr7\Factory\StreamFactory;

/**
 * Class AccountAuthenticationTest
 */
final class AccountAuthenticationTest extends TestCase
{
    private string $directory;

    /**
     * @inheritDoc
     */
    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/slim-first-admin-'.bin2hex(random_bytes(16));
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
     * Keeps ordinary readiness public and refuses account routes when account storage is not supported
     */
    public function testInvalidAccountConfigurationDoesNotDisableReadiness(): void
    {
        $app = require dirname(__DIR__, 2).'/bootstrap/app.php';
        $container = $app->getContainer();
        self::assertInstanceOf(Container::class, $container);
        $container['app.public_dir'] = $this->directory;
        $container['account.private_dir'] = $this->directory;
        $container['account.database_url'] = 'unsupported://invalid-settings.example.test/fixture';
        $factory = new ServerRequestFactory();
        $base = 'https://preview.example.test';
        $https = ['HTTPS' => 'on'];

        $readiness = $app->handle($factory->createServerRequest('GET', 'http://localhost/'));
        self::assertSame(200, $readiness->getStatusCode());
        self::assertSame('Fight Slim starter is ready.', (string) $readiness->getBody());
        $public = $app->handle($factory->createServerRequest('GET', $base.'/', $https));
        self::assertSame(200, $public->getStatusCode());
        self::assertSame('Fight Slim starter is ready.', (string) $public->getBody());
        $page = $app->handle($factory->createServerRequest('GET', $base.'/sign-in', $https));
        self::assertSame(404, $page->getStatusCode());
        self::assertStringNotContainsString('invalid-settings.example.test', (string) $page->getBody());
        $api = $app->handle($factory->createServerRequest('GET', $base.'/api/v1/auth/csrf', $https));
        self::assertSame(403, $api->getStatusCode());
        self::assertSame('no-store', $api->getHeaderLine('Cache-Control'));
        self::assertSame([], $api->getHeader('Set-Cookie'));
        self::assertStringNotContainsString('invalid-settings.example.test', (string) $api->getBody());
        self::assertSame(['.', '..'], scandir($this->directory));
    }

    /**
     * Preserves the first administrator and expiry across package operations on real SQLite storage
     */
    public function testFirstAccessPreservesRoleAndContainsStaleAndExpiredSessions(): void
    {
        $database = new AccountDatabase($this->directory.'/selected.sqlite');
        $database->prepare(dirname(__DIR__, 2).'/migrations/001-account-sessions.sql');
        $app = require dirname(__DIR__, 2).'/bootstrap/app.php';
        $container = $app->getContainer();
        self::assertInstanceOf(Container::class, $container);
        $container['account.private_dir'] = $this->directory;
        $container['account.database_url'] = 'sqlite:///'.$this->directory.'/selected.sqlite';
        $connection = $container->get('account.connection');
        self::assertFileDoesNotExist($this->directory.'/account.sqlite');
        $grants = new SqliteActivationGrants($connection);
        $sessions = new SqliteRefreshSessions($connection);
        $roles = new SqliteFirstAdminRole($connection);
        $users = new SqliteUsers($connection, $roles, $sessions);
        $clock = new class(new DateTimeImmutable('2030-01-02T12:00:00Z')) implements Clock {
            public function __construct(public DateTimeImmutable $at)
            {
            }

            public function now(): DateTimeImmutable
            {
                return $this->at;
            }
        };
        AccountSettings::prepare($this->directory, 'https://preview.example.test');
        SqliteLoginThrottle::prepare($this->directory.'/admission.sqlite');
        $container->set(Clock::class, static fn (): Clock => $clock);

        // This seam tests committed authority before delivery; the mail test exercises the real command worker.
        $container->set(CommandBus::class, fn (): CommandBus => $this->createStub(CommandBus::class));
        $cipher = $container->get(SodiumInvitationCipher::class);
        $firstAdmin = $container->get(InviteFirstAdmin::class);
        $email = EmailAddress::fromString('first-admin@example.test');
        self::assertSame(CredentialDeliveryStatus::PENDING, $firstAdmin->invite($email));
        try {
            $firstAdmin->invite(EmailAddress::fromString('different@example.test'));
            self::fail('Bootstrap cannot issue for a second address.');
        } catch (StateConflict) {
            self::assertSame(1, $connection->fetchOne('SELECT count(*) FROM account_user'));
        }

        $pending = $users->getByEmail($email);
        self::assertNotNull($pending);
        $roleId = $pending->getRoleIds()[0];
        $role = $roles->getById($roleId);
        self::assertTrue($role?->isManaged());
        $grant = $grants->getLatestByUserId($pending->getId());
        self::assertNotNull($grant);
        $deliveryMaterial = $grant->getDelivery()->getEncryptedMaterial();
        self::assertNotNull($deliveryMaterial);
        $credential = $cipher->decrypt($deliveryMaterial);

        $authentication = $container->get(UserAuthentication::class);
        $lifecycle = $container->get(SessionLifecycle::class);
        $password = bin2hex(random_bytes(32));
        $connection->executeStatement(<<<'SQL'
            CREATE TEMP TRIGGER refuse_test_session BEFORE INSERT ON account_refresh_session
            BEGIN SELECT RAISE(ABORT, 'Test session write refusal'); END
            SQL);
        try {
            $authentication->activate($pending->getId(), $credential, $password);
            self::fail('Session insertion must succeed before activation can commit.');
        } catch (DriverException) {
            self::assertSame(UserState::PENDING_ACTIVATION, $users->getByEmail($email)?->getState());
            self::assertFalse($grants->getById($grant->getId())?->isConsumed());
        } finally {
            $connection->executeStatement('DROP TRIGGER refuse_test_session');
        }

        $activation = $authentication->activate($pending->getId(), $credential, $password);
        $current = $users->getByEmail($email);
        self::assertSame(UserState::ACTIVE, $current?->getState());
        self::assertTrue($current?->hasRole($roleId));
        self::assertTrue($grants->getById($grant->getId())?->isConsumed());
        self::assertNotNull($sessions->getById($activation->getRefreshSessionId()));

        try {
            $authentication->activate($pending->getId(), $credential, $password);
            self::fail('The consumed invitation cannot be used again.');
        } catch (AuthenticationRequired) {
            self::assertSame(1, $connection->fetchOne('SELECT count(*) FROM account_refresh_session'));
        }

        $login = $authentication->login($email->canonical(), $password);
        $clock->at = $clock->now()->modify('+10 seconds');
        $rotated = $lifecycle->refresh($login->getRefreshCredential()->toString());
        self::assertSame(RefreshOutcome::ROTATED, $rotated->getOutcome());
        $rotatedTokens = $rotated->getTokenSet();
        self::assertNotNull($rotatedTokens);

        $loginId = $login->getRefreshSessionId();
        $before = $this->refreshState($connection);
        $stale = $login->getRefreshCredential()->toString();
        $conflict = $app->handle($this->refreshRequest($app, $stale));
        self::assertSame(409, $conflict->getStatusCode());
        self::assertFalse($conflict->hasHeader('Set-Cookie'));
        $this->assertRefusal($conflict, 'State conflict.');
        self::assertTrue($this->refreshState($connection) === $before, 'Bounded refusal must not change session state');

        $access = $rotatedTokens->getAccessToken()->toString();
        self::assertSame(200, $this->principal($app, $access)->getStatusCode());
        $request = $this->refreshRequest($app, $rotatedTokens->getRefreshCredential()->toString());
        self::assertSame(403, $app->handle($request->withoutHeader('Origin'))->getStatusCode());
        self::assertSame(403, $app->handle($request->withoutHeader('X-CSRF-Proof'))->getStatusCode());
        self::assertTrue($this->refreshState($connection) === $before, 'Invalid admission must not change session state');

        $clock->at = $clock->now()->modify('+6 seconds');
        $terminal = $app->handle($this->refreshRequest($app, $stale));
        $this->assertSignedOut($terminal);
        [$expectedSessions, $expectedHistory] = $before;
        foreach ($expectedSessions as &$row) {
            if ($row['id'] === $loginId->toString()) {
                $row['revoked'] = 1;
                $row['revision'] = 2;
            }
        }
        unset($row);
        self::assertTrue(
            $this->refreshState($connection) === [$expectedSessions, $expectedHistory],
            'Only the affected family is revoked; credentials and history must not change'
        );
        self::assertSame(401, $this->principal($app, $access)->getStatusCode(), 'Revoked bearer must be refused');

        $otherAccess = $activation->getAccessToken()->toString();
        self::assertSame(200, $this->principal($app, $otherAccess)->getStatusCode());
        $clock->at = $activation->getAccessTokenExpiresAt();
        $expired = $this->principal($app, $otherAccess);
        self::assertSame(401, $expired->getStatusCode());
        $this->assertRefusal($expired, 'Authentication required.');

        $before = $this->refreshState($connection);
        $clock->at = $clock->now()->modify('+1 day');
        $this->assertSignedOut($app->handle($this->refreshRequest($app, $activation->getRefreshCredential()->toString())));
        self::assertTrue($this->refreshState($connection) === $before, 'Expiry must not rotate or revoke the session');
    }

    /**
     * Captures session rows for equality checks without printing stored digests on failure
     *
     * @return array{array<array<string, mixed>>, array<array<string, mixed>>}
     */
    private function refreshState(Connection $connection): array
    {
        return [
            $connection->fetchAllAssociative('SELECT * FROM account_refresh_session ORDER BY id'),
            $connection->fetchAllAssociative('SELECT * FROM account_refresh_history ORDER BY session_id, revision')
        ];
    }

    /**
     * Checks that failures return a safe envelope and no access authority
     */
    private function assertRefusal(ResponseInterface $response, string $message): void
    {
        self::assertSame('no-store', $response->getHeaderLine('Cache-Control'));
        $body = json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR);
        self::assertTrue($body === ['status' => 'fail', 'data' => ['message' => $message]], 'Expected only the safe failure envelope');
    }

    /**
     * Checks that terminal refusals only clear the owned cookies
     */
    private function assertSignedOut(ResponseInterface $response): void
    {
        self::assertSame(401, $response->getStatusCode());
        self::assertSame('Bearer', $response->getHeaderLine('WWW-Authenticate'));
        $this->assertRefusal($response, 'Authentication required.');
        $expiry = '=; Path=/api/v1/auth; Secure; HttpOnly; SameSite=Strict; Expires=Thu, 01 Jan 1970 00:00:00 GMT';
        self::assertTrue($response->getHeader('Set-Cookie') === [AccountCookies::REFRESH.$expiry, AccountCookies::NONCE.$expiry]);
    }

    /**
     * Reads the live application's principal route using in-memory PSR transport and a controlled clock
     */
    private function principal(App $app, #[\SensitiveParameter] string $access): ResponseInterface
    {
        return $app->handle(new ServerRequestFactory()->createServerRequest(
            'GET', 'https://preview.example.test/api/v1/me', ['HTTPS' => 'on']
        )->withHeader('Authorization', 'Bearer '.$access));
    }

    /**
     * Builds a browser-profile request with a freshly bootstrapped proof
     */
    private function refreshRequest(App $app, #[\SensitiveParameter] string $refresh): ServerRequestInterface
    {
        $requests = new ServerRequestFactory();
        $base = 'https://preview.example.test';
        $server = ['HTTPS' => 'on'];
        $csrf = $app->handle($requests->createServerRequest('GET', $base.'/api/v1/auth/csrf', $server));
        self::assertSame(200, $csrf->getStatusCode());
        $cookie = explode(';', $csrf->getHeaderLine('Set-Cookie'))[0];
        $proof = json_decode((string) $csrf->getBody(), true, 8, JSON_THROW_ON_ERROR)['data']['proof'];

        return $requests->createServerRequest('POST', $base.'/api/v1/auth/refresh', $server)
            ->withHeader('Origin', $base)->withHeader('X-CSRF-Proof', $proof)
            ->withHeader('Cookie', $cookie.'; '.AccountCookies::REFRESH.'='.$refresh)
            ->withHeader('Content-Type', 'application/json')->withBody(new StreamFactory()->createStream('{}'));
    }
}
