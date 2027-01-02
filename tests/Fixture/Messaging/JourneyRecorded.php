<?php

declare(strict_types=1);

namespace Tests\Fixture\Messaging;

use Fight\Common\Domain\Messaging\Event\Event;

final readonly class JourneyRecorded implements Event
{
    public function __construct(private string $value)
    {
    }

    public static function fromArray(array $data): static
    {
        return new self((string) $data['value']);
    }

    /**
     * Returns the recorded journey value
     */
    public function value(): string
    {
        return $this->value;
    }

    public function toArray(): array
    {
        return ['value' => $this->value];
    }
}
