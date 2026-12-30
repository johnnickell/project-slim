<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Adapter\Persistence\Account\AccountDatabase;
use App\Adapter\Persistence\Account\AccountSettings;
use Doctrine\DBAL\Connection;
use Fight\AccessControl\Application\AccessControl\User\Authentication\UserAuthentication;
use Fight\AccessControl\Domain\AccessControl\RefreshSession\Event\RefreshSessionRevoked;
use Fight\AccessControl\Domain\AccessControl\Role\RoleId;
use Fight\AccessControl\Domain\AccessControl\Role\RoleRevision;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\Common\Application\Service\Container;
use Fight\Common\Domain\Utility\ClassName;
use Psr\Http\Message\ResponseInterface;
use Slim\App;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Psr7\Factory\StreamFactory;

/**
 * Class OwnedSessionsTest
 */
final class OwnedSessionsTest extends PostgresTestCase
{
    private const string ORIGIN = 'https://preview.example.test';
    private string $directory;

    /**
     * @inheritDoc
     */
    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/slim-owned-sessions-'.bin2hex(random_bytes(16));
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
     * Proves safe owner-only pages, refused mutations without side effects, and targeted committed revocation
     */
    public function testOwnSessionContract(): void
    {
        $database = $this->postgres();
        AccountSettings::prepare($this->directory, self::ORIGIN);
        $app = require dirname(__DIR__, 2).'/bootstrap/app.php';
        $container = $app->getContainer();
        self::assertInstanceOf(Container::class, $container);
        $container['account.private_dir'] = $this->directory;
        $container->set(AccountDatabase::class, static fn (): AccountDatabase => $database);
        $connection = $container->get(Connection::class);
        $owner = UserId::generate()->toString();
        $other = UserId::generate()->toString();
        $password = bin2hex(random_bytes(24));
        $this->seed($connection, $owner, $other, password_hash($password, PASSWORD_BCRYPT));
        $authentication = $container->get(UserAuthentication::class);
        $current = $authentication->login('owner@example.test', $password);
        $target = $authentication->login('owner@example.test', $password);
        $unprivileged = $authentication->login('other@example.test', $password);
        $access = $current->getAccessToken()->toString();
        $otherAccess = $unprivileged->getAccessToken()->toString();
        $mine = '/api/v1/me/sessions';
        $targetPath = $mine.'/'.$target->getRefreshSessionId()->toString();
        $foreignPath = $mine.'/'.$unprivileged->getRefreshSessionId()->toString();
        $currentPath = $mine.'/'.$current->getRefreshSessionId()->toString();

        $page = $this->request($app, 'GET', $mine.'?page=1&per_page=25', $access);
        self::assertSame(200, $page->getStatusCode());
        self::assertSame('no-store', $page->getHeaderLine('Cache-Control'));
        $data = json_decode((string) $page->getBody(), true, 8, JSON_THROW_ON_ERROR)['data'];
        self::assertSame(2, $data['total_records']);
        self::assertSame([$current->getRefreshSessionId()->toString(), $target->getRefreshSessionId()->toString()], array_column($data['records'], 'session_id'));
        self::assertSame([true, false], array_column($data['records'], 'current'));
        foreach ($data['records'] as $record) {
            self::assertSame([
                'session_id', 'browser_family', 'device_class', 'created_at', 'last_activity_at', 'idle_expires_at',
                'absolute_expires_at', 'remembered', 'current'
            ], array_keys($record));
        }

        $before = $this->state($connection);
        self::assertSame(401, $this->request($app, 'GET', $mine)->getStatusCode());
        self::assertSame(403, $this->request($app, 'GET', $mine, $otherAccess)->getStatusCode());
        self::assertSame(401, $this->request($app, 'DELETE', $targetPath)->getStatusCode());
        self::assertSame(403, $this->request($app, 'DELETE', $targetPath, $otherAccess)->getStatusCode());
        self::assertSame(403, $this->request($app, 'GET', $mine.'?owner=other', $otherAccess)->getStatusCode());
        self::assertSame(401, $this->request($app, 'DELETE', $targetPath, body: '[]')->getStatusCode());
        self::assertSame(400, $this->request($app, 'DELETE', $targetPath, $access, body: '[]')->getStatusCode());
        self::assertSame(403, $this->request($app, 'DELETE', $targetPath, $access, false)->getStatusCode());

        $connection->delete('account_owned_session_permission', ['user_id' => $owner, 'permission' => 'DELETE_OWN_SESSIONS']);
        self::assertSame(200, $this->request($app, 'GET', $mine, $access)->getStatusCode());
        self::assertSame(403, $this->request($app, 'DELETE', $targetPath, $access)->getStatusCode());
        $connection->insert('account_owned_session_permission', ['user_id' => $owner, 'permission' => 'DELETE_OWN_SESSIONS']);
        $connection->delete('account_owned_session_permission', ['user_id' => $owner, 'permission' => 'READ_OWN_SESSIONS']);
        self::assertSame(403, $this->request($app, 'GET', $mine, $access)->getStatusCode());
        $connection->insert('account_owned_session_permission', ['user_id' => $owner, 'permission' => 'READ_OWN_SESSIONS']);
        $wrongOwner = $this->request($app, 'DELETE', $foreignPath, $access);
        self::assertSame(409, $wrongOwner->getStatusCode());
        self::assertSame((string) $wrongOwner->getBody(), (string) $this->request(
            $app, 'DELETE', $mine.'/'.UserId::generate()->toString(), $access
        )->getBody());
        $self = $this->request($app, 'DELETE', $currentPath, $access);
        self::assertSame(409, $self->getStatusCode());
        self::assertJsonStringEqualsJsonString('{"status":"fail","data":{"intent":"use_logout"}}', (string) $self->getBody());
        self::assertTrue($before === $this->state($connection), 'A refused request must not change persisted session authority.');

        self::assertSame(0, $connection->fetchOne('SELECT count(*) FROM account_audit'));
        $events = [];
        $container->get('messaging.event.dispatcher')->addHandler(
            ClassName::underscore(RefreshSessionRevoked::class),
            static function () use (&$events, $connection): void {
                $events[] = [
                    $connection->isTransactionActive(),
                    $connection->fetchOne('SELECT count(*) FROM account_audit')
                ];
            }
        );
        $connection->executeStatement('ALTER TABLE account_audit ADD CONSTRAINT audit_fixture_failure CHECK (false)');
        $failed = $this->request($app, 'DELETE', $targetPath, $access);
        self::assertSame(500, $failed->getStatusCode());
        self::assertSame('Internal server error.', json_decode((string) $failed->getBody(), true)['message']);
        self::assertTrue($before === $this->state($connection), 'Audit failure must not change session authority.');
        self::assertSame(0, $connection->fetchOne('SELECT count(*) FROM account_audit'));
        self::assertSame([], $events);
        $connection->executeStatement('ALTER TABLE account_audit DROP CONSTRAINT audit_fixture_failure');

        $commit = $this->request($app, 'DELETE', $targetPath, $access);
        self::assertSame(200, $commit->getStatusCode());
        self::assertJsonStringEqualsJsonString('{"status":"success","data":null}', (string) $commit->getBody());
        self::assertSame([], $commit->getHeader('Set-Cookie'));
        $after = $this->state($connection);
        $id = $target->getRefreshSessionId()->toString();
        $before[$id]['revoked'] = 1;
        ++$before[$id]['revision'];
        self::assertTrue($before === $after, 'Only the target revision and revocation bit may change.');
        self::assertSame(409, $this->request($app, 'DELETE', $targetPath, $access)->getStatusCode());
        self::assertSame(401, $this->request($app, 'GET', '/api/v1/me', $target->getAccessToken()->toString())->getStatusCode());
        self::assertSame(200, $this->request($app, 'GET', '/api/v1/me', $access)->getStatusCode());
        self::assertTrue($after === $this->state($connection), 'A stale intent must not change persisted session authority.');
        $rows = $connection->fetchFirstColumn('SELECT evidence FROM account_audit');
        self::assertCount(1, $rows);
        $fact = json_decode($rows[0], true, flags: JSON_THROW_ON_ERROR);
        self::assertSame('refresh_session.revoked', $fact['action']);
        self::assertEquals(['kind' => 'user', 'id' => $owner], $fact['actor']);
        self::assertEquals(['kind' => 'user', 'id' => $owner], $fact['subject']);
        self::assertSame($id, $fact['facts']['session_id']);
        self::assertNotEmpty($fact['correlation']['message_id']);
        self::assertSame([[false, 1]], $events);
    }

    /**
     * Supplies two synthetic accounts with the same role but grants permissions only to the claimed account
     */
    private function seed(Connection $connection, string $owner, string $other, #[\SensitiveParameter] string $hash): void
    {
        $role = RoleId::generate()->toString();
        $time = '2025-01-01T00:00:00.000000Z';
        $connection->insert('account_role', [
            'id' => $role, 'name' => 'ROLE_SUPER_ADMIN', 'revision' => RoleRevision::initial()->toString(),
            'created_at' => $time, 'updated_at' => $time
        ]);
        foreach ([$owner => 'owner@example.test', $other => 'other@example.test'] as $id => $email) {
            $connection->insert('account_user', [
                'id' => $id, 'email' => $email, 'canonical_email' => $email, 'state' => 'active',
                'created_at' => $time, 'updated_at' => $time, 'password_hash' => $hash, 'authentication_version' => 1,
                'authentication_revision' => 1, 'assignment_revision' => 1, 'canonical_email_revision' => 1,
                'role_id' => $role
            ]);
        }

        $connection->insert('account_first_admin', ['singleton' => 1, 'user_id' => $owner]);
    }

    /**
     * Drives the real Slim transport without persisting or printing credentials
     *
     * @param App<Container> $app
     */
    private function request(
        App $app,
        string $method,
        string $path,
        #[\SensitiveParameter] ?string $bearer = null,
        bool $origin = true,
        string $body = '{}'
    ): ResponseInterface {
        $request = new ServerRequestFactory()->createServerRequest($method, self::ORIGIN.$path, ['HTTPS' => 'on']);
        if ($bearer !== null) {
            $request = $request->withHeader('Authorization', 'Bearer '.$bearer);
        }
        if ($method === 'DELETE') {
            $request = $request->withHeader('Content-Type', 'application/json')->withBody(new StreamFactory()->createStream($body));
            if ($origin) {
                $request = $request->withHeader('Origin', self::ORIGIN);
            }
        }

        return $app->handle($request);
    }

    /**
     * Reads session state by identifier without making credentials part of failure diagnostics
     *
     * @return array<string, array<string, mixed>>
     */
    private function state(Connection $connection): array
    {
        return $connection->fetchAllAssociativeIndexed(
            'SELECT id, user_id, authentication_version, revoked, revision FROM account_refresh_session ORDER BY id'
        );
    }
}
