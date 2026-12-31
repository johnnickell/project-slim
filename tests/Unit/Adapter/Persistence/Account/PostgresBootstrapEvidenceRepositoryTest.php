<?php

declare(strict_types=1);

namespace Tests\Unit\Adapter\Persistence\Account;

use App\Adapter\Persistence\Account\PostgresBootstrapEvidenceRepository;
use App\Adapter\Persistence\Migration\PostgresMigrations;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Fight\AccessControl\Domain\AccessControl\ActivationGrant\ActivationDeliveryId;
use Fight\AccessControl\Domain\AccessControl\Audit\SystemId;
use Fight\AccessControl\Domain\AccessControl\Bootstrap\BootstrapEligibility;
use Fight\AccessControl\Domain\AccessControl\Bootstrap\BootstrapEvidence;
use Fight\AccessControl\Domain\AccessControl\Role\RoleId;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Class PostgresBootstrapEvidenceRepositoryTest
 */
final class PostgresBootstrapEvidenceRepositoryTest extends TestCase
{
    /**
     * Defaults to ineligible unless the locked, prepared installation proves otherwise
     */
    #[DataProvider('installationStates')]
    public function testEligibilityClassifiesOnlyProvenStoreState(
        bool $transaction,
        bool $prepared,
        string $occupiedIn,
        BootstrapEligibility $expected
    ): void {
        $connection = $this->createStub(Connection::class);
        $connection->method('isTransactionActive')->willReturn($transaction);
        $connection->method('fetchFirstColumn')->willReturnCallback(static fn (string $query): array =>
            str_contains($query, 'account_schema') ? [$prepared ? 7 : 6] : PostgresMigrations::VERSIONS);
        $connection->method('fetchOne')->willReturnCallback(static fn (string $query): int|false =>
            $occupiedIn !== '' && str_contains($query, $occupiedIn) ? 1 : false);
        $repository = new PostgresBootstrapEvidenceRepository($connection, RoleId::generate());

        self::assertSame($expected, $repository->getEligibilityUnderGuard());
    }

    /**
     * Supplies each meaningful source of eligibility or refusal
     *
     * @return iterable<string, array{bool, bool, string, BootstrapEligibility}>
     */
    public static function installationStates(): iterable
    {
        yield 'not fenced' => [false, true, '', BootstrapEligibility::UNKNOWN];
        yield 'not prepared' => [true, false, '', BootstrapEligibility::UNKNOWN];
        yield 'committed' => [true, true, 'account_bootstrap_evidence', BootstrapEligibility::COMMITTED];
        yield 'legacy attempt' => [true, true, 'account_first_admin', BootstrapEligibility::PENDING];
        yield 'marked invitation' => [true, true, 'account_activation_grant', BootstrapEligibility::PENDING];
        yield 'existing assignment' => [true, true, 'account_user', BootstrapEligibility::OCCUPIED];
        yield 'eligible' => [true, true, '', BootstrapEligibility::ELIGIBLE];
    }

    /**
     * Never acknowledges absent permanent evidence
     */
    #[DataProvider('recordingResults')]
    public function testRecordingRequiresATransactionAndAnInsertedRow(bool $transaction, int $count): void
    {
        $evidence = new BootstrapEvidence(
            SystemId::generate(),
            UserId::generate(),
            ActivationDeliveryId::generate(),
            new DateTimeImmutable('2030-01-01T01:00:00Z')
        );
        $connection = $this->createMock(Connection::class);
        $connection->method('isTransactionActive')->willReturn($transaction);
        $connection->expects($transaction ? self::once() : self::never())->method('insert')->with(
            'account_bootstrap_evidence',
            [
                'singleton'              => 1,
                'system_id'              => $evidence->systemId->toString(),
                'user_id'                => $evidence->userId->toString(),
                'activation_delivery_id' => $evidence->activationDeliveryId->toString(),
                'occurred_at'            => '2030-01-01T01:00:00.000000Z'
            ]
        )->willReturn($count);
        $repository = new PostgresBootstrapEvidenceRepository($connection, RoleId::generate());
        if (!$transaction || $count !== 1) {
            $this->expectException(LogicException::class);
        }

        $repository->add($evidence);
    }

    /**
     * Supplies the legal write and failure dispositions
     *
     * @return iterable<string, array{bool, int}>
     */
    public static function recordingResults(): iterable
    {
        yield 'written' => [true, 1];
        yield 'not written' => [true, 0];
        yield 'outside transaction' => [false, 0];
    }
}
