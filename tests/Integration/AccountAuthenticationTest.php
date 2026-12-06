<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Adapter\Http\Account\AccountCookies;
use App\Adapter\Persistence\Account\AccountDatabase;
use App\Adapter\Persistence\Account\AccountSettings;
use App\Adapter\Persistence\Account\SodiumInvitationCipher;
use App\Adapter\Persistence\Account\SqliteAccountUnitOfWork;
use App\Adapter\Persistence\Account\SqliteActivationGrants;
use App\Adapter\Persistence\Account\SqliteFirstAdminInvitation;
use App\Adapter\Persistence\Account\SqliteFirstAdminRole;
use App\Adapter\Persistence\Account\SqliteLoginThrottle;
use App\Adapter\Persistence\Account\SqliteRefreshSessions;
use App\Adapter\Persistence\Account\SqliteUsers;
use DateTimeImmutable;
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
     * Preserves the first administrator and expiry across package operations on real SQLite storage
     */
    public function testFirstAccessPreservesRoleAndRejectsExpiredSessionWithoutRotation(): void
    {
        $database = new AccountDatabase($this->directory.'/account.sqlite');
        $database->prepare(dirname(__DIR__, 2).'/migrations/001-account-sessions.sql');
        $connection = $database->open();
        $unit = new SqliteAccountUnitOfWork($connection);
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
        $app = require dirname(__DIR__, 2).'/bootstrap/app.php';
        $container = $app->getContainer();
        self::assertInstanceOf(Container::class, $container);
        $container['account.private_dir'] = $this->directory;
        $container->set('account.connection', static fn () => $connection);
        $container->set(Clock::class, static fn (): Clock => $clock);

        $cipher = new SodiumInvitationCipher(random_bytes(32));
        // This seam tests committed authority before delivery; the mail test exercises the real command worker.
        $firstAdmin = new SqliteFirstAdminInvitation(
            $connection, $unit, $users, $roles, $grants, $cipher, $clock, $this->createStub(CommandBus::class)
        );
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
        self::assertSame(
            RefreshOutcome::CONFLICT,
            $lifecycle->refresh($login->getRefreshCredential()->toString())->getOutcome()
        );
        $access = $rotatedTokens->getAccessToken()->toString();
        self::assertSame(200, $this->principal($app, $access)->getStatusCode());
        $clock->at = $rotatedTokens->getAccessTokenExpiresAt();
        $expired = $this->principal($app, $access);
        self::assertSame(401, $expired->getStatusCode());
        self::assertSame('no-store', $expired->getHeaderLine('Cache-Control'));

        $refresh = $rotatedTokens->getRefreshCredential()->toString();
        $request = $this->refreshRequest($app, $refresh);
        self::assertSame(403, $app->handle($request->withoutHeader('Origin'))->getStatusCode());
        self::assertSame(403, $app->handle($request->withoutHeader('X-CSRF-Proof'))->getStatusCode());
        self::assertSame(1, $sessions->getById($login->getRefreshSessionId())?->getRevision());

        $clock->at = $clock->now()->modify('+1 day');
        self::assertSame(401, $app->handle($this->refreshRequest($app, $refresh))->getStatusCode());
        $stored = $sessions->getById($login->getRefreshSessionId());
        self::assertSame(1, $stored?->getRevision());
        self::assertFalse($stored?->isRevoked());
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
