<?php

declare(strict_types=1);

namespace App\Adapter\Http\Account;

use DateTimeZone;
use Fight\AccessControl\Domain\AccessControl\RefreshSession\Query\SessionView;
use Fight\Common\Domain\Repository\ResultSet;
use Psr\Http\Message\ResponseInterface;

/**
 * Class OwnedSessionsResponder
 */
final readonly class OwnedSessionsResponder
{
    /**
     * Constructs OwnedSessionsResponder
     */
    public function __construct(private AccountResponder $response)
    {
    }

    /**
     * Returns the browser's allowlisted session page without owner IDs or credential state
     *
     * @phpstan-param ResultSet<SessionView> $page
     */
    public function respond(ResultSet $page): ResponseInterface
    {
        $utc = new DateTimeZone('UTC');
        $records = [];
        foreach ($page->records() as $session) {
            $records[] = [
                'session_id'          => $session->getSessionId()->toString(),
                'browser_family'      => 'Unknown',
                'device_class'        => 'unknown',
                'created_at'          => $session->getCreatedAt()->setTimezone($utc)->format(DATE_ATOM),
                'last_activity_at'    => $session->getLastActivityAt()->setTimezone($utc)->format(DATE_ATOM),
                'idle_expires_at'     => $session->getIdleExpiresAt()->setTimezone($utc)->format(DATE_ATOM),
                'absolute_expires_at' => $session->getAbsoluteExpiresAt()->setTimezone($utc)->format(DATE_ATOM),
                'remembered'          => $session->isRemembered(),
                'current'             => $session->isCurrent()
            ];
        }

        return $this->response->respond([
            'page'          => $page->page(),
            'per_page'      => $page->perPage(),
            'total_pages'   => max(1, $page->totalPages()),
            'total_records' => $page->totalRecords(),
            'records'       => $records
        ]);
    }
}
