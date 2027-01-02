<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Adapter\Http\Account\AccountCookies;
use App\Adapter\Http\Account\ActionAccess;
use App\Adapter\Http\Attribute\OpenApiOperation;
use App\Adapter\Http\Attribute\OpenApiResponse;
use App\Adapter\Persistence\Account\AccountDatabase;
use App\Adapter\Persistence\Account\AccountSettings;
use App\Adapter\Persistence\Account\PostgresActivationGrants;
use Doctrine\DBAL\Connection;
use Fight\AccessControl\Application\AccessControl\User\Authentication\UserAuthentication;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\ActivationOrigin;
use Fight\AccessControl\Domain\AccessControl\Audit\AuditAction;
use Fight\AccessControl\Domain\AccessControl\CredentialDelivery\CredentialDeliveryStatus;
use Fight\AccessControl\Domain\AccessControl\ManagedPolicy\ManagedPolicy;
use Fight\AccessControl\Domain\AccessControl\Role\RoleRevision;
use Fight\AccessControl\Domain\AccessControl\User\Command\InvitePendingUser;
use Fight\AccessControl\Domain\AccessControl\User\Event\UserInvited;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\Common\Application\Error\Exception\PermissionDenied;
use Fight\Common\Application\Messaging\Command\CommandBus;
use Fight\Common\Application\Messaging\Event\SynchronousEventDispatcher;
use Fight\Common\Application\Service\Container;
use Fight\Common\Domain\Messaging\Event\EventMessage;
use Fight\Common\Domain\Utility\ClassName;
use Fight\Common\Domain\Value\Internet\EmailAddress;
use ReflectionMethod;
use SensitiveParameter;
use Slim\App;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Psr7\Factory\StreamFactory;

/**
 * Class InvitationIssuanceTest
 */
final class InvitationIssuanceTest extends PostgresTestCase
{
    private const string ORIGIN = 'https://invitations.example.test';
    private const string PATH = '/api/v1/invitations';

    /**
     * Proves live admission, durable intake and local capture without opening the captured message
     */
    public function testInviterIssuesOnePendingUserAndCaptureStartsAfterCommit(): void
    {
        $database = $this->postgres();
        $directory = sys_get_temp_dir().'/slim-invitation-http-'.bin2hex(random_bytes(8));
        AccountSettings::prepare($directory, self::ORIGIN);
        $capture = getenv('ACCOUNT_MAIL_CAPTURE_DIR');
        $mailer = getenv('MAILER_DSN');
        putenv('ACCOUNT_MAIL_CAPTURE_DIR='.$directory);
        putenv('MAILER_DSN');
        $reader = $database->open();
        try {
            $app = (static fn (): App => require dirname(__DIR__, 2).'/bootstrap/app.php')();
            $container = $app->getContainer();
            self::assertInstanceOf(Container::class, $container);
            $container['account.private_dir'] = $directory;
            $container->set(AccountDatabase::class, static fn (): AccountDatabase => $database);
            $this->assertRouteContract($app);
            $actor = UserId::generate()->toString();
            $password = bin2hex(random_bytes(16));
            $connection = $container->get(Connection::class);
            $this->seedInviter($connection, $container->get(ManagedPolicy::class), $actor, $password);
            $tokens = $container->get(UserAuthentication::class)->login('inviter@example.test', $password);
            $bearer = $tokens->getAccessToken()->toString();
            $body = ['email' => 'invitee@example.test'];

            $this->request($app, 401, $body);
            $this->request($app, 403, $body, $bearer);
            try {
                $container->get(CommandBus::class)->execute(new InvitePendingUser(
                    UserId::fromString($actor),
                    UserId::generate(),
                    EmailAddress::fromString($body['email'])
                ));
                self::fail('The invitation write admitted an actor without a grant.');
            } catch (PermissionDenied) {
                self::assertSame([1, 0, 0], $this->counts($reader));
                self::assertSame([], glob($directory.'/*.eml'));
            }
            $connection->delete('account_owned_session_permission', ['user_id' => $actor]);
            $connection->insert('account_invitation_grant', ['user_id' => $actor]);
            $this->request($app, 401, $body, cookie: $tokens->getRefreshCredential()->toString());
            foreach ([[], ['email' => 'not an address'], $body + ['role' => 'ROLE_USER']] as $invalid) {
                $this->request($app, 400, $invalid, $bearer);
            }
            $this->request($app, 409, ['email' => 'inviter@example.test'], $bearer);
            $this->request($app, 403, [], $bearer, method: 'GET', path: '/api/v1/users');
            $this->request($app, 403, ['name' => 'ROLE_OTHER'], $bearer, path: '/api/v1/roles');
            $this->request($app, 405, [], $bearer, method: 'GET');
            self::assertSame([1, 0, 0], $this->counts($reader));
            self::assertSame([], glob($directory.'/*.eml'));

            $committedAtEvent = [];
            $grants = new PostgresActivationGrants($reader);
            $container->get(SynchronousEventDispatcher::class)->addHandler(
                ClassName::underscore(UserInvited::class),
                static function (EventMessage $message) use ($reader, $grants, $actor, &$committedAtEvent): void {
                    /** @var UserInvited $invited */
                    $invited = $message->payload();
                    $userId = $invited->getUserId();
                    $committedAtEvent[] = [
                        $reader->fetchOne('SELECT state FROM account_user WHERE id = ?', [$userId->toString()]),
                        $grants->getLatestByUserId($userId)?->getDelivery()->getStatus(),
                        $reader->fetchOne(
                            "SELECT count(*) FROM account_audit WHERE evidence::jsonb->>'action' = ?
                             AND evidence::jsonb#>>'{actor,id}' = ? AND evidence::jsonb#>>'{subject,id}' = ?",
                            [AuditAction::USER_INVITED->value, $actor, $userId->toString()]
                        )
                    ];
                },
                priority: 100
            );
            $intake = $this->request($app, 202, $body, $bearer);
            self::assertSame('success', $intake['status']);
            self::assertSame(['user_id'], array_keys($intake['data']));
            $user = UserId::fromString($intake['data']['user_id']);
            self::assertSame([['pending_activation', CredentialDeliveryStatus::PENDING, 1]], $committedAtEvent);
            $this->request($app, 403, [], $bearer, method: 'GET', path: '/api/v1/users/'.$user->toString());
            self::assertSame(['pending_activation', 'ROLE_USER'], $reader->fetchNumeric(
                'SELECT u.state, r.name FROM account_user u JOIN account_role r ON r.id = u.role_id
                 WHERE u.id = ? AND u.additional_role_id IS NULL AND r.managed',
                [$user->toString()]
            ));
            $grant = $grants->getLatestByUserId($user);
            self::assertNotNull($grant);
            self::assertFalse($grant->isBootstrap());
            self::assertSame(ActivationOrigin::PRIVATE_INVITATION, $grant->getOrigin());
            self::assertSame(CredentialDeliveryStatus::DELIVERED, $grant->getDelivery()->getStatus());
            $file = $directory.'/'.$grant->getDelivery()->getId()->toString().'.eml';
            self::assertFileExists($file);
            self::assertSame(0600, fileperms($file) & 0777);

            $this->request($app, 409, $body, $bearer);
            $connection->delete('account_invitation_grant', ['user_id' => $actor]);
            $this->request($app, 403, ['email' => 'another@example.test'], $bearer);
            self::assertSame([2, 1, 1], $this->counts($reader));
            self::assertCount(1, glob($directory.'/*.eml') ?: []);
        } finally {
            putenv($capture === false ? 'ACCOUNT_MAIL_CAPTURE_DIR' : 'ACCOUNT_MAIL_CAPTURE_DIR='.$capture);
            putenv($mailer === false ? 'MAILER_DSN' : 'MAILER_DSN='.$mailer);
            $reader->close();
            foreach (glob($directory.'/*') ?: [] as $file) {
                unlink($file);
            }
            rmdir($directory);
        }
    }

    /**
     * Seeds a synthetic active User with both managed Roles and one unrelated Permission
     */
    private function seedInviter(
        Connection $connection,
        ManagedPolicy $policy,
        string $actor,
        #[SensitiveParameter] string $password
    ): void {
        $roles = [];
        $now = '2025-01-01T00:00:00.000000Z';
        foreach ($policy->getRoles() as $definition) {
            $name = $definition->getName()->toString();
            $roles[$name] = $definition->getId()->toString();
            $connection->insert('account_role', [
                'id'         => $roles[$name],
                'name'       => $name,
                'managed'    => 'true',
                'revision'   => RoleRevision::initial()->toString(),
                'created_at' => $now,
                'updated_at' => $now
            ]);
        }
        $connection->insert('account_user', [
            'id'                       => $actor,
            'email'                    => 'inviter@example.test',
            'canonical_email'          => 'inviter@example.test',
            'state'                    => 'active',
            'created_at'               => $now,
            'updated_at'               => $now,
            'password_hash'            => password_hash($password, PASSWORD_BCRYPT),
            'authentication_version'   => 1,
            'authentication_revision'  => 1,
            'assignment_revision'      => 1,
            'canonical_email_revision' => 1,
            'role_id'                  => $roles['ROLE_SUPER_ADMIN'],
            'additional_role_id'       => $roles['ROLE_USER']
        ]);
        $connection->insert('account_owned_session_permission', [
            'user_id' => $actor, 'permission' => 'READ_OWN_SESSIONS'
        ]);
    }

    /**
     * Checks the source-backed contract attached to the sole registered invitation route
     */
    private function assertRouteContract(App $app): void
    {
        $routes = array_values(array_filter($app->getRouteCollector()->getRoutes(), static fn ($route): bool =>
            $route->getPattern() === self::PATH));
        self::assertCount(1, $routes);
        self::assertSame(['POST'], $routes[0]->getMethods());
        $callable = $routes[0]->getCallable();
        self::assertSame(['INVITE_USERS'], ActionAccess::inspect($callable));
        [$action, $method] = explode(':', $callable);
        $operation = new ReflectionMethod($action, $method)->getAttributes(OpenApiOperation::class)[0]->newInstance();
        self::assertSame('bearer', $operation->security());
        self::assertSame(['email'], array_keys($operation->bodyProperties()));
        self::assertSame('email', $operation->bodyProperties()['email']['format']);
        $response = new ReflectionMethod($operation->responder(), 'respond')
            ->getAttributes(OpenApiResponse::class)[0]->newInstance();
        self::assertSame($operation->operationId(), $response->operationId());
        self::assertSame(202, $response->status());
        self::assertSame(['user_id'], $response->successData()['required']);
        self::assertSame($response->successData(), $response->failureData()[503]);
    }

    /**
     * Counts fixture records without projecting restricted contents
     */
    private function counts(Connection $reader): array
    {
        return $reader->fetchNumeric('SELECT (SELECT count(*) FROM account_user),
            (SELECT count(*) FROM account_activation_grant), (SELECT count(*) FROM account_audit)');
    }

    /**
     * Sends a native same-origin request through Slim and checks safe response headers and shape
     */
    private function request(
        App $app,
        int $status,
        array $body,
        #[SensitiveParameter] ?string $bearer = null,
        #[SensitiveParameter] ?string $cookie = null,
        string $method = 'POST',
        string $path = self::PATH
    ): array {
        $request = new ServerRequestFactory()->createServerRequest($method, self::ORIGIN.$path, ['HTTPS' => 'on'])
            ->withHeader('Origin', self::ORIGIN)->withHeader('Content-Type', 'application/json')
            ->withBody(new StreamFactory()->createStream(json_encode((object) $body, JSON_THROW_ON_ERROR)));
        if ($bearer !== null) {
            $request = $request->withHeader('Authorization', 'Bearer '.$bearer);
        }
        if ($cookie !== null) {
            $request = $request->withHeader('Cookie', AccountCookies::REFRESH.'='.$cookie);
        }
        $response = $app->handle($request);
        self::assertSame($status, $response->getStatusCode(), $path);
        self::assertSame('no-store', $response->getHeaderLine('Cache-Control'));
        self::assertSame([], $response->getHeader('Set-Cookie'));
        if ($status === 401) {
            self::assertSame('Bearer', $response->getHeaderLine('WWW-Authenticate'));
        }
        $envelope = json_decode((string) $response->getBody(), true, 8, JSON_THROW_ON_ERROR);
        if ($status !== 202) {
            self::assertSame('fail', $envelope['status']);
            self::assertSame(['message'], array_keys($envelope['data']));
        }

        return $envelope;
    }
}
