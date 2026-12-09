<?php

declare(strict_types=1);

namespace App\Application\Account;

use Fight\AccessControl\Domain\AccessControl\RefreshSession\RefreshSessionId;
use Fight\AccessControl\Domain\AccessControl\User\UserId;

/**
 * Class AccountPrincipal
 *
 * Carries live identity and public authority resolved by a trusted entry from one account snapshot
 */
final readonly class AccountPrincipal
{
    /**
     * Constructs AccountPrincipal
     *
     * @param UserId           $userId
     * @param RefreshSessionId $sessionId
     * @param array            $view
     *
     * @phpstan-param array{user_id: string, email: string, roles: list<string>, permissions: list<string>} $view
     */
    public function __construct(public UserId $userId, public RefreshSessionId $sessionId, public array $view)
    {
    }
}
