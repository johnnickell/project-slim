<?php

declare(strict_types=1);

namespace App\Adapter\Http\Account;

use App\Adapter\Persistence\Account\CurrentAccountPrincipal;
use Fight\AccessControl\Domain\AccessControl\RefreshSession\Query\ListActiveSessions;
use Fight\AccessControl\Domain\AccessControl\RefreshSession\Query\SessionView;
use Fight\AccessControl\Domain\AccessControl\RefreshSession\RefreshSessionId;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\Common\Adapter\Http\Error\SafeHttpFailure;
use Fight\Common\Application\Error\Exception\PermissionDenied;
use Fight\Common\Application\Messaging\Query\QueryBus;
use Fight\Common\Domain\Repository\Pagination;
use Fight\Common\Domain\Repository\ResultSet;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Class ListOwnedSessionsAction
 */
final readonly class ListOwnedSessionsAction
{
    /**
     * Constructs ListOwnedSessionsAction
     */
    public function __construct(
        private CurrentAccountPrincipal $principal,
        private QueryBus $queries,
        private OwnedSessionsResponder $response
    ) {
    }

    /**
     * Lists owned usable sessions with live Bearer and READ_OWN_SESSIONS
     *
     * GET /api/v1/me/sessions accepts only page (1–1000, default 1) and per_page (1–100, default 25).
     * No caller-supplied identity or sort.
     * Returns 200 with ascending creation-time records, 400 for invalid pagination, 401/403 for denied access.
     */
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $access = AccountInput::bearer($request);
        $pagination = $this->pagination($request->getUri()->getQuery());
        $page = $this->principal->withAuthority($access, function (
            UserId $user,
            RefreshSessionId $session,
            array $principal
        ) use ($pagination): ResultSet {
            if (!in_array('READ_OWN_SESSIONS', $principal['permissions'], true)) {
                throw new PermissionDenied();
            }

            /** @var ResultSet<SessionView> $page */
            $page = $this->queries->fetch(new ListActiveSessions($user, $user, $session, $pagination));

            return $page;
        });

        return $this->response->respond($page);
    }

    /**
     * Parses the two canonical paging fields without accepting duplicate or rewritten keys
     */
    private function pagination(string $query): Pagination
    {
        $fields = [];
        foreach ($query === '' ? [] : explode('&', $query) as $field) {
            if (
                preg_match('/\A(page|per_page)=([1-9][0-9]{0,3})\z/', $field, $matches) !== 1
                || isset($fields[$matches[1]]) || (int) $matches[2] > ($matches[1] === 'page' ? 1000 : 100)
            ) {
                throw SafeHttpFailure::badRequest();
            }

            $fields[$matches[1]] = (int) $matches[2];
        }

        return Pagination::strict($fields['page'] ?? 1, $fields['per_page'] ?? 25);
    }
}
