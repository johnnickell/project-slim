<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Adapter\Persistence\Account\AccountDatabase;
use App\Adapter\Persistence\Account\AccountSettings;
use App\Adapter\Persistence\Account\SqliteAccountUnitOfWork;
use App\Adapter\Persistence\Account\SqliteActivationGrants;
use App\Adapter\Persistence\Account\SqliteLoginThrottle;
use DateTimeImmutable;
use Doctrine\DBAL\Exception\LockWaitTimeoutException;
use Fight\AccessControl\Application\AccessControl\Timing\Service\Clock;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\ActivationCredential;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\ActivationGrant;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\ActivationOrigin;
use Fight\AccessControl\Domain\AccessControl\CredentialDelivery\CredentialDeliveryStatus;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\Common\Domain\Value\Internet\EmailAddress;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Class AccountStorageTest
 */
final class AccountStorageTest extends TestCase
{
    private string $directory;

    /**
     * @inheritDoc
     */
    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/slim-account-'.bin2hex(random_bytes(16));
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
     * Rejects a nonregular admission entry during preflight without creating or opening storage
     */
    public function testStoragePreflightRefusesDanglingAdmissionLink(): void
    {
        $selected = $this->directory.'/selected.sqlite';
        $admission = $this->directory.'/admission.sqlite';
        $unrelated = $this->directory.'/unrelated';
        symlink($unrelated, $admission);

        try {
            AccountDatabase::configured('sqlite:///'.$selected, $this->directory);
            self::fail('Expected preflight to refuse the admission entry.');
        } catch (RuntimeException $failure) {
            self::assertSame('Admission storage must be a regular SQLite file.', $failure->getMessage());
        }

        self::assertSame($unrelated, readlink($admission));
        self::assertFileDoesNotExist($unrelated);
        self::assertFileDoesNotExist($selected);
        self::assertFileDoesNotExist($this->directory.'/settings.json');
    }

    /**
     * Checks that repeat setup preserves the same checkout-owned secrets
     */
    public function testRepeatPreparationKeepsKeys(): void
    {
        $first = AccountSettings::prepare($this->directory, 'https://task.example.test');
        $again = AccountSettings::prepare($this->directory, 'https://task.example.test');

        self::assertTrue(hash_equals($first->tokenKey, $again->tokenKey));
        self::assertTrue(hash_equals($first->deliveryKey, $again->deliveryKey));
        self::assertFalse(hash_equals($first->tokenKey, $first->deliveryKey));
    }

    /**
     * Checks that another origin cannot silently take over existing state
     */
    public function testPreparationRefusesDifferentOrigin(): void
    {
        AccountSettings::prepare($this->directory, 'https://task.example.test');

        $this->expectException(RuntimeException::class);
        AccountSettings::prepare($this->directory, 'https://another.example.test');
    }

    /**
     * Rejects malformed settings without interpreting a noncanonical key
     */
    public function testSettingsRejectNoncanonicalKey(): void
    {
        $path = $this->directory.'/settings.json';
        file_put_contents($path, json_encode([
            'origin' => 'https://task.example.test',
            'token_key' => str_repeat('A', 64),
            'delivery_key' => str_repeat('b', 64)
        ], JSON_THROW_ON_ERROR));
        chmod($path, 0600);
        $this->expectExceptionMessage('Invalid private account key.');
        $this->expectException(RuntimeException::class);

        AccountSettings::open($this->directory);
    }

    /**
     * Persists direct delivery expiry and removes the ciphertext of an unclaimed invitation
     */
    public function testExpiredInvitationLosesRecoverableMaterial(): void
    {
        $database = new AccountDatabase($this->directory.'/account.sqlite');
        $database->prepare(dirname(__DIR__, 2).'/migrations/001-account-sessions.sql');
        $connection = $database->open();
        $unit = new SqliteAccountUnitOfWork($connection);
        $grants = new SqliteActivationGrants($connection);
        $now = new DateTimeImmutable('2030-01-01T00:00:00Z');
        $expires = $now->modify('+1 day');
        $grant = ActivationGrant::issue(
            ActivationOrigin::PRIVATE_INVITATION,
            UserId::generate(),
            ActivationCredential::fromString(str_repeat('a', 64)),
            $now,
            $expires,
            EmailAddress::fromString('synthetic@example.test'),
            'synthetic encrypted material'
        );
        self::assertTrue($unit->commitTransactional(static fn (): bool => $grants->add($grant)));
        self::assertTrue($unit->commitTransactional(static fn (): bool => $grants->replace(
            $grant,
            $grant->expireDeliveryAt($expires)
        )));
        $stored = new SqliteActivationGrants($database->open())->getById($grant->getId());

        self::assertNotNull($stored);
        self::assertSame(CredentialDeliveryStatus::EXPIRED, $stored->getDelivery()->getStatus());
        self::assertFalse($stored->getDelivery()->hasRecoverableMaterial());
    }

    /**
     * Shares a rolling budget across connections and restores it at the expiry boundary
     */
    public function testLoginBudgetRenewsAfterFifteenMinutes(): void
    {
        $path = $this->directory.'/admission.sqlite';
        SqliteLoginThrottle::prepare($path);
        $clock = $this->createStub(Clock::class);
        $now = new DateTimeImmutable('@2000');
        $clock->method('now')->willReturnOnConsecutiveCalls(
            $now, $now, $now, $now, $now, new DateTimeImmutable('@2899'), new DateTimeImmutable('@2900')
        );
        $throttle = SqliteLoginThrottle::forPreparedFile($path, str_repeat('k', 32), $clock);
        $email = EmailAddress::fromString('Applicant@Example.test');
        for ($attempt = 0; $attempt < 5; $attempt++) {
            self::assertTrue($throttle->allows($email));
        }

        $canonical = EmailAddress::fromString('applicant@example.test');
        self::assertFalse($throttle->allows($canonical));
        self::assertTrue($throttle->allows($canonical));
    }

    /**
     * Checks the serialized writer boundary against a competing SQLite connection
     */
    public function testWriterFenceIsHeldUntilRollback(): void
    {
        $database = new AccountDatabase($this->directory.'/account.sqlite');
        $migration = dirname(__DIR__, 2).'/migrations/001-account-sessions.sql';
        $database->prepare($migration);
        $database->prepare($migration);
        $first = $database->open();
        $second = $database->open();
        $second->executeStatement('PRAGMA busy_timeout = 1');
        $owner = new SqliteAccountUnitOfWork($first);
        $competitor = new SqliteAccountUnitOfWork($second);

        $abort = new RuntimeException('Abort the first write.');
        try {
            $owner->commitTransactional(static function () use ($abort, $competitor, $first): never {
                try {
                    $competitor->commitTransactional(static fn (): never => throw new RuntimeException('Entered'));
                    self::fail('The second writer entered before the first released its fence.');
                } catch (LockWaitTimeoutException) {
                    $first->executeStatement('INSERT INTO account_write_fence VALUES (1)');
                    throw $abort;
                }
            });
        } catch (RuntimeException $failure) {
            self::assertSame($abort, $failure);
        }

        $count = $competitor->commitTransactional(static fn (): mixed => $second->fetchOne(
            'SELECT COUNT(*) FROM account_write_fence'
        ));
        self::assertSame(0, $count);
    }
}
