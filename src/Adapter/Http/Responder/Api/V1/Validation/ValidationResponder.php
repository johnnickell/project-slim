<?php

declare(strict_types=1);

namespace App\Adapter\Http\Responder\Api\V1\Validation;

use App\Adapter\Http\Responder\Api\V1\AccountResponder;
use Fight\Common\Application\Attribute\Validation;
use Fight\Common\Application\Validation\RulesParser;
use Psr\Http\Message\ResponseInterface;

/**
 * Class ValidationResponder
 */
final readonly class ValidationResponder
{
    private const array CLIENT_FIELDS = [
        'email'                 => 'email',
        'password'              => 'password',
        'password_confirmation' => 'passwordConfirmation',
        'current_password'      => 'currentPassword'
    ];

    /**
     * Constructs ValidationResponder
     */
    public function __construct(private AccountResponder $accountResponder)
    {
    }

    /**
     * Projects only the allowlisted browser fields and rules from the runtime declaration
     */
    public function respond(string $formName, Validation $validation): ResponseInterface
    {
        $fields = [];
        foreach (RulesParser::parse($validation->rules()) as $field => $rules) {
            if (!isset(self::CLIENT_FIELDS[$field])) {
                continue;
            }

            $publicRules = [];
            foreach ($rules as ['type' => $type, 'args' => $arguments]) {
                $message = match ($type) {
                    'Required'  => 'This field is required.',
                    'Type'      => 'Enter text.',
                    'MinLength' => 'Enter at least '.$arguments[0].' characters.',
                    'MaxLength' => 'Enter at most '.$arguments[0].' characters.',
                    'Same'      => 'Passwords must match.',
                    default     => null
                };
                if ($message !== null) {
                    $publicRules[] = [
                        'type'       => $type,
                        'args'       => $arguments,
                        'message'    => $message,
                        'depends_on' => $type === 'Same' ? $arguments : []
                    ];
                }
            }
            $fields[$field] = ['client_field' => self::CLIENT_FIELDS[$field], 'rules' => $publicRules];
        }

        return $this->accountResponder->respond([
            'schema_version' => 1,
            'revision'       => hash('sha256', json_encode($fields, JSON_THROW_ON_ERROR)),
            'form_name'      => $formName,
            'fields'         => $fields
        ]);
    }
}
