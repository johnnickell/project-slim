<?php

declare(strict_types=1);

namespace App\Adapter\Http\Account;

use Fight\Common\Adapter\Http\Error\SafeHttpFailure;

/**
 * Enum AccountForm
 *
 * Declares each accepted mutation shape and its allowlisted public subset.
 */
enum AccountForm: string
{
    case LOGIN = 'login';
    case ACTIVATION = 'invitation_activation';
    case SESSION = 'session';
    case RESET_REQUEST = 'password_reset_request';
    case RESET_COMPLETION = 'password_reset_completion';
    case PASSWORD_CHANGE = 'password_change';
    case CREATE_ROLE = 'create_role';
    case RENAME_ROLE = 'rename_role';
    case CONFIRMED_ROLE_REVISION = 'confirmed_role_revision';

    /**
     * Rejects extra, missing or invalid values before the Action can receive any input
     *
     * @param array<string, mixed> $input
     *
     * @return array<string, bool|string>
     */
    public function validate(#[\SensitiveParameter] array $input): array
    {
        $fields = $this->fields();
        if (count($input) !== count($fields)) {
            throw SafeHttpFailure::badRequest();
        }

        $validated = [];
        foreach ($fields as $name => $rule) {
            $value = $input[$name] ?? null;
            if ($rule === null && is_bool($value)) {
                $validated[$name] = $value;
                continue;
            }

            if (!is_string($value) || $rule === null || str_contains($value, "\0")) {
                throw SafeHttpFailure::badRequest();
            }

            $length = mb_strlen($value, 'UTF-8');
            if ($length < $rule[1] || $length > $rule[2]) {
                throw SafeHttpFailure::badRequest();
            }

            $validated[$name] = $value;
        }

        $uuid = '/\A[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/';
        if (
            (isset($validated['confirm']) && $validated['confirm'] !== true)
            || (isset($validated['password_confirmation'])
                && $validated['password'] !== $validated['password_confirmation'])
            || (isset($validated['credential']) && (
                preg_match('/\A[0-9a-f]{64}\z/', (string) $validated['credential']) !== 1
                || preg_match($uuid, (string) $validated['user_id']) !== 1
            ))
        ) {
            throw SafeHttpFailure::badRequest();
        }

        return $validated;
    }

    /**
     * Projects only public inputs with the shared browser package's safe rule vocabulary
     *
     * @return array<string, mixed>
     */
    public function publicSchema(): array
    {
        $fields = [];
        foreach ($this->fields() as $wire => $rule) {
            if ($rule === null || in_array($wire, ['user_id', 'credential'], true)) {
                continue;
            }

            [$client, $min, $max] = $rule;
            $rules = [
                self::publicRule('Required', [], 'This field is required.'),
                self::publicRule('Type', ['string'], 'Enter text.'),
                self::publicRule('MinLength', [(string) $min], 'Enter at least '.$min.' characters.'),
                self::publicRule('MaxLength', [(string) $max], 'Enter at most '.$max.' characters.')
            ];
            if ($wire === 'password_confirmation') {
                $rules[] = self::publicRule('Same', ['password'], 'Passwords must match.', ['password']);
            }

            $fields[$wire] = ['client_field' => $client, 'rules' => $rules];
        }

        return [
            'schema_version' => 1,
            'revision'       => hash('sha256', json_encode($fields, JSON_THROW_ON_ERROR)),
            'form_name'      => $this->value,
            'fields'         => $fields
        ];
    }

    /**
     * Describes one safe browser rule
     *
     * @phpstan-param list<string> $args
     * @phpstan-param list<string> $dependencies
     *
     * @return array{type: string, args: list<string>, message: string, depends_on: list<string>}
     */
    private static function publicRule(string $type, array $args, string $message, array $dependencies = []): array
    {
        return ['type' => $type, 'args' => $args, 'message' => $message, 'depends_on' => $dependencies];
    }

    /**
     * Declares exactly the admitted JSON fields and scalar bounds
     *
     * @return array<string, array{string, int, int}|null>
     */
    private function fields(): array
    {
        return match ($this) {
            self::LOGIN      => [
                'email'    => ['email', 1, 254],
                'password' => ['password', 1, 128],
                'remember' => null
            ],
            self::ACTIVATION, self::RESET_COMPLETION => [
                'user_id'               => ['userId', 36, 36],
                'credential'            => ['credential', 64, 64],
                'password'              => ['password', 12, 128],
                'password_confirmation' => ['passwordConfirmation', 12, 128]
            ],
            self::RESET_REQUEST => ['email' => ['email', 1, 254]],
            self::PASSWORD_CHANGE => [
                'current_password'      => ['currentPassword', 1, 128],
                'password'              => ['password', 12, 128],
                'password_confirmation' => ['passwordConfirmation', 12, 128]
            ],
            self::CREATE_ROLE => ['name' => ['name', 6, 255]],
            self::RENAME_ROLE => [
                'name'              => ['name', 6, 255],
                'expected_revision' => ['expectedRevision', 38, 46]
            ],
            self::CONFIRMED_ROLE_REVISION => [
                'expected_revision' => ['expectedRevision', 38, 46],
                'confirm'           => null
            ],
            self::SESSION => []
        };
    }
}
