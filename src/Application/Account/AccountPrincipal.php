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
    public function __construct(private UserId $userId, private RefreshSessionId $sessionId, private array $view)
    {
    }

    /**
     * Returns the authenticated User identifier
     */
    public function userId(): UserId
    {
        return $this->userId;
    }

    /**
     * Returns the current session identifier
     */
    public function sessionId(): RefreshSessionId
    {
        return $this->sessionId;
    }

    /**
     * Returns the safe account view
     *
     * @phpstan-return array{user_id: string, email: string, roles: list<string>, permissions: list<string>}
     */
    public function view(): array
    {
        return $this->view;
    }
}
