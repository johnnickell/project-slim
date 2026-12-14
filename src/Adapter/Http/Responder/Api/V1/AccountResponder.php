<?php

declare(strict_types=1);

namespace App\Adapter\Http\Responder\Api\V1;

use Fight\Common\Adapter\Http\Psr17\JSendResponseFactory;
use Fight\Common\Application\Http\JSend\JSendEnvelope;
use Fight\Common\Domain\Type\Arrayable;
use Psr\Http\Message\ResponseInterface;
use SensitiveParameter;

/**
 * Class AccountResponder
 */
final readonly class AccountResponder
{
    /**
     * Constructs AccountResponder
     */
    public function __construct(private JSendResponseFactory $responseFactory)
    {
    }

    /**
     * Sends an explicit public projection in the browser API envelope
     *
     * @param array<string, mixed>|null $data
     */
    public function respond(#[SensitiveParameter] ?array $data = null, int $status = 200): ResponseInterface
    {
        $view = $data === null ? null : new readonly class ($data) implements Arrayable {
            /**
             * Constructs the public response data
             *
             * @param array<string, mixed> $data
             */
            public function __construct(#[SensitiveParameter] private array $data)
            {
            }

            /**
             * @inheritDoc
             */
            public function toArray(): array
            {
                return $this->data;
            }
        };

        return $this->responseFactory->fromEnvelope(
            JSendEnvelope::success($view),
            $status,
            ['Cache-Control' => 'no-store']
        );
    }
}
