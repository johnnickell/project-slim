<?php

declare(strict_types=1);

namespace Tests\Fixture;

use DateTimeImmutable;
use Fight\AccessControl\Application\AccessControl\Timing\Service\Clock;

/**
 * Class MutableClock
 *
 * Advances test time without relying on the system clock
 */
final class MutableClock implements Clock
{
    /**
     * Constructs MutableClock
     */
    public function __construct(private DateTimeImmutable $time)
    {
    }

    /**
     * @inheritDoc
     */
    public function now(): DateTimeImmutable
    {
        return $this->time;
    }

    /**
     * Sets the time returned by the clock
     */
    public function setTime(DateTimeImmutable $time): void
    {
        $this->time = $time;
    }
}
