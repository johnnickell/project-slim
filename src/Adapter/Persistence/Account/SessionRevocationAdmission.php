<?php

declare(strict_types=1);

namespace App\Adapter\Persistence\Account;

use Closure;
use LogicException;

/**
 * Class SessionRevocationAdmission
 *
 * Binds live account admission to one synchronous command without putting a Bearer token on the bus.
 */
final class SessionRevocationAdmission
{
    /** @var Closure(): void|null */
    private ?Closure $check = null;
    private bool $used = false;

    /**
     * Runs one dispatch and discards its admission on success or failure
     *
     * @phpstan-param Closure(): void $check
     * @phpstan-param Closure(): void $dispatch
     */
    public function dispatch(Closure $check, Closure $dispatch): void
    {
        if ($this->check !== null) {
            throw new LogicException('Session revocation admission is already bound.');
        }

        $this->check = $check;
        try {
            $dispatch();
        } finally {
            $this->check = null;
            $this->used = false;
        }
    }

    /**
     * Checks live caller admission inside the SQLite writer fence before this command may mutate
     */
    public function admit(): void
    {
        if ($this->check === null || $this->used) {
            throw new LogicException('Session revocation requires live admission.');
        }

        $this->used = true;
        ($this->check)();
    }
}
