<?php

declare(strict_types=1);

namespace App\Adapter\Http\Account;

use Fight\Common\Application\Error\Exception\ResourceNotFound;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Class ValidationAction
 */
final readonly class ValidationAction
{
    /**
     * Constructs ValidationAction
     */
    public function __construct(private AccountResponder $response)
    {
    }

    /**
     * Describes exactly one of the two publicly supported browser forms
     *
     * @phpstan-param array<string, string> $args
     */
    public function handle(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        $form = match ($args['form'] ?? null) {
            'login'                 => AccountForm::LOGIN,
            'invitation_activation' => AccountForm::ACTIVATION,
            'password_reset_request' => AccountForm::RESET_REQUEST,
            'password_reset_completion' => AccountForm::RESET_COMPLETION,
            'password_change' => AccountForm::PASSWORD_CHANGE,
            default                 => throw new ResourceNotFound('Public form unavailable.')
        };

        return $this->response->respond($form->publicSchema());
    }
}
