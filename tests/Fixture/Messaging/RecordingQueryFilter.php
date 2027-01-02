<?php

declare(strict_types=1);

namespace Tests\Fixture\Messaging;

use Fight\Common\Application\Messaging\Query\QueryFilter;
use Fight\Common\Domain\Messaging\Query\QueryMessage;

final class RecordingQueryFilter implements QueryFilter
{
    /** @var list<string> */
    private array $processed = [];

    public function process(QueryMessage $queryMessage, callable $next): void
    {
        $this->processed[] = $queryMessage->payload()::class;
        $next($queryMessage);
    }

    /**
     * Returns the query classes processed by this filter
     *
     * @return list<string>
     */
    public function processed(): array
    {
        return $this->processed;
    }
}
