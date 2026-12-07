<?php

declare(strict_types=1);

namespace App\Adapter\Http\Account;

use App\Adapter\Persistence\Account\CurrentAccountPrincipal;
use Fight\Common\Application\Error\Exception\AuthenticationRequired;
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
    public function __construct(private CurrentAccountPrincipal $principal, private AccountResponder $response)
    {
    }

    /**
     * Returns the current principal admitted by the presented access token
     */
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $authorization = $request->getHeader('Authorization');
        if (
            count($authorization) !== 1 || strlen($authorization[0]) > 2055 || preg_match(
                '/\ABearer ([a-zA-Z0-9_-]+\.[a-zA-Z0-9_-]+\.[a-zA-Z0-9_-]+)\z/',
                $authorization[0],
                $matches
            ) !== 1
        ) {
            throw new AuthenticationRequired();
        }

        return $this->response->respond($this->principal->read($matches[1]));
    }
}
