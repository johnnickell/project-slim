<?php

declare(strict_types=1);

namespace Tests\Unit\Adapter\Persistence\Account;

use App\Adapter\Persistence\Account\PostgresAuditEvidenceRepository;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Fight\AccessControl\Domain\AccessControl\Audit\AuditAction;
use Fight\AccessControl\Domain\AccessControl\Audit\AuditEvidence;
use Fight\AccessControl\Domain\AccessControl\Audit\AuditRoleRevisions;
use Fight\AccessControl\Domain\AccessControl\Audit\AuditSubject;
use Fight\AccessControl\Domain\AccessControl\Role\RoleId;
use Fight\AccessControl\Domain\AccessControl\Role\RoleRevision;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use LogicException;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Class PostgresAuditEvidenceRepositoryTest
 */
final class PostgresAuditEvidenceRepositoryTest extends TestCase
{
    /**
     * Refuses standalone inserts
     */
    public function testRequiresAnEnclosingTransaction(): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->method('isTransactionActive')->willReturn(false);
        $connection->expects(self::never())->method('insert');
        $this->expectException(LogicException::class);

        new PostgresAuditEvidenceRepository($connection)->add(self::evidence());
    }

    /**
     * Appends all canonical facts, including the nullable predecessor and precise time
     */
    public function testPreservesCanonicalEvidence(): void
    {
        $evidence = self::evidence();
        $connection = $this->createMock(Connection::class);
        $connection->method('isTransactionActive')->willReturn(true);
        $connection->expects(self::once())->method('insert')->with('account_role_audit', [
            'id'       => $evidence->getId()->toString(),
            'evidence' => json_encode($evidence->toArray(), JSON_THROW_ON_ERROR)
        ])->willReturn(1);

        new PostgresAuditEvidenceRepository($connection)->add($evidence);
    }

    /**
     * Fails closed if storage reports no append
     */
    public function testRefusesASuppressedInsert(): void
    {
        $connection = $this->createStub(Connection::class);
        $connection->method('isTransactionActive')->willReturn(true);
        $connection->method('insert')->willReturn(0);
        $this->expectException(RuntimeException::class);

        new PostgresAuditEvidenceRepository($connection)->add(self::evidence());
    }

    /**
     * Builds a typed package outcome for storage
     */
    private static function evidence(): AuditEvidence
    {
        return AuditEvidence::record(
            UserId::generate(),
            new AuditSubject(RoleId::generate()),
            AuditAction::ROLE_CREATED,
            new DateTimeImmutable('2026-01-01T12:00:00.123456+00:00'),
            new AuditRoleRevisions(null, RoleRevision::initial()),
            null
        );
    }
}
