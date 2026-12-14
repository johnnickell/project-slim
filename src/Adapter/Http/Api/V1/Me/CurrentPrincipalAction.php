<?php

declare(strict_types=1);

namespace App\Adapter\Http\Api\V1\Me;

use App\Adapter\Http\Account\AccountInput;
use App\Adapter\Http\Responder\Api\V1\AccountResponder;
use App\Adapter\Persistence\Account\CurrentAccountPrincipal;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Class CurrentPrincipalAction
 */
final readonly class CurrentPrincipalAction
{
    /**
     * Constructs CurrentPrincipalAction
     */
    public function __construct(private CurrentAccountPrincipal $principal, private AccountResponder $accountResponder)
    {
    }

    /**
     * Returns the current principal admitted by the presented access token
     */
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        return $this->accountResponder->respond($this->principal->read(AccountInput::bearer($request)));
    }
}
