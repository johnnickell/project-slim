<?php

declare(strict_types=1);

namespace App\Adapter\Http\Api\V1\Validation;

use App\Adapter\Http\Account\AccountInput;
use App\Adapter\Http\Api\V1\Auth\ActivateAction;
use App\Adapter\Http\Api\V1\Auth\ChangePasswordAction;
use App\Adapter\Http\Api\V1\Auth\CompletePasswordResetAction;
use App\Adapter\Http\Api\V1\Auth\LoginAction;
use App\Adapter\Http\Api\V1\Auth\RequestPasswordResetAction;
use App\Adapter\Http\Responder\Api\V1\Validation\ValidationResponder;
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
    public function __construct(private ValidationResponder $validationResponder)
    {
    }

    /**
     * Returns an allowlisted public form from its owning Action
     *
     * @phpstan-param array<string, string> $arguments
     */
    public function handle(
        ServerRequestInterface $request,
        ResponseInterface $response,
        array $arguments
    ): ResponseInterface {
        $formName = $arguments['form'] ?? '';
        $action = match ($formName) {
            'login'                     => LoginAction::class,
            'invitation_activation'     => ActivateAction::class,
            'password_reset_request'    => RequestPasswordResetAction::class,
            'password_reset_completion' => CompletePasswordResetAction::class,
            'password_change'           => ChangePasswordAction::class,
            default                     => throw new ResourceNotFound('Public form unavailable.')
        };

        return $this->validationResponder->respond($formName, AccountInput::validationFor($action));
    }
}
