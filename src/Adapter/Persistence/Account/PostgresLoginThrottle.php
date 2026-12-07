<?php

declare(strict_types=1);

namespace App\Adapter\Persistence\Account;

use Closure;
use Doctrine\DBAL\Connection;
use Fight\AccessControl\Application\AccessControl\Timing\Service\Clock;
use Fight\AccessControl\Application\AccessControl\User\Service\LoginThrottle;
use Fight\Common\Domain\Value\Internet\EmailAddress;
use RuntimeException;
use SensitiveParameter;

/**
 * Class PostgresLoginThrottle
 *
 * Commits admission independently so a rejected password cannot refund attempts.
 */
final readonly class PostgresLoginThrottle implements LoginThrottle
{
    /**
     * Constructs PostgresLoginThrottle
     *
     * @param Closure $openAdmission Each operation owns a separate connection
     *
     * @phpstan-param Closure(): Connection $openAdmission
     */
    public function __construct(
        private Closure $openAdmission,
        #[SensitiveParameter] private string $key,
        private Clock $clock
    ) {
    }

    /**
     * @inheritDoc
     */
    public function allows(EmailAddress $email): bool
    {
        return $this->admit('email:'.$email->canonical(), 5);
    }

    /**
     * Checks the work limit before dispatch, separately from email admission inside the package
     */
    public function allowsEndpoint(string $operation): bool
    {
        return $this->admit('endpoint:'.$operation, 300);
    }

    /**
     * Applies and charges one rolling budget without storing raw identity values
     */
    private function admit(string $name, int $limit): bool
    {
        $db = ($this->openAdmission)();
        try {
            return $db->transactional(function (Connection $db) use ($name, $limit): bool {
                $db->executeStatement('SET TRANSACTION ISOLATION LEVEL READ COMMITTED');
                $db->executeStatement("SET LOCAL lock_timeout = '1s'");
                $db->executeStatement('LOCK TABLE attempt IN SHARE ROW EXCLUSIVE MODE');
                $now = $this->clock->now()->getTimestamp();
                $db->executeStatement('DELETE FROM attempt WHERE at <= ?', [$now - 900]);
                $bucket = hash_hmac('sha256', $name, $this->key);
                $count = $db->fetchOne('SELECT count(*) FROM attempt WHERE bucket = ?', [$bucket]);
                if (!is_int($count)) {
                    throw new RuntimeException('Account admission returned an invalid count.');
                }

                if ($count >= $limit) {
                    return false;
                }

                $db->insert('attempt', ['bucket' => $bucket, 'at' => $now]);

                return true;
            });
        } finally {
            $db->close();
        }
    }
}
