<?php

declare(strict_types=1);

namespace Tests\Fixture\Messaging;

use Fight\Common\Application\Messaging\Command\CommandFilter;
use Fight\Common\Domain\Messaging\Command\CommandMessage;

final class RecordingCommandFilter implements CommandFilter
{
    /** @var list<string> */
    private array $processed = [];

    public function process(CommandMessage $commandMessage, callable $next): void
    {
        $this->processed[] = $commandMessage->payload()::class;
        $next($commandMessage);
    }

    /**
     * Returns the command classes processed by this filter
     *
     * @return list<string>
     */
    public function processed(): array
    {
        return $this->processed;
    }
}
