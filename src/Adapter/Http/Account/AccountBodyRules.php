<?php

declare(strict_types=1);

namespace App\Adapter\Http\Account;

/**
 * Class AccountBodyRules
 */
final class AccountBodyRules
{
    public const string TEXT = 'required|type[string]';
    public const array TEXT_ERRORS = [
        'required'   => 'This field is required.',
        'type'       => 'Enter text.',
        'min_length' => 'Enter at least %2$s characters.',
        'max_length' => 'Enter at most %2$s characters.'
    ];
    public const array EMAIL = [
        'field'  => 'email',
        'label'  => 'Email',
        'rules'  => self::TEXT.'|min_length[1]|max_length[254]',
        'errors' => self::TEXT_ERRORS
    ];
    public const array LOGIN_PASSWORD = [
        'field'  => 'password',
        'label'  => 'Password',
        'rules'  => self::TEXT.'|min_length[1]|max_length[128]',
        'errors' => self::TEXT_ERRORS
    ];
    public const array REMEMBER = [
        'field' => 'remember', 'label' => 'Remember', 'rules' => 'required|type[bool]', 'serverOnly' => true
    ];
    public const array USER_ID = [
        'field'      => 'user_id',
        'label'      => 'User ID',
        'rules'      => self::TEXT.'|match[~\A[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z~]',
        'serverOnly' => true
    ];
    public const array CREDENTIAL = [
        'field'      => 'credential',
        'label'      => 'Credential',
        'rules'      => self::TEXT.'|match[~\A[0-9a-f]{64}\z~]',
        'serverOnly' => true
    ];
    public const array NEW_PASSWORD = [
        'field'  => 'password',
        'label'  => 'Password',
        'rules'  => self::TEXT.'|min_length[12]|max_length[128]',
        'errors' => self::TEXT_ERRORS
    ];
    public const array CONFIRMATION = [
        'field'  => 'password_confirmation',
        'label'  => 'Password confirmation',
        'rules'  => self::TEXT.'|min_length[12]|max_length[128]|same[password]',
        'errors' => self::TEXT_ERRORS + ['same' => 'Passwords must match.']
    ];
    public const array CURRENT_PASSWORD = [
        'field'  => 'current_password',
        'label'  => 'Current password',
        'rules'  => self::TEXT.'|min_length[1]|max_length[128]',
        'errors' => self::TEXT_ERRORS
    ];
    public const array NO_NULL_BYTE = ['rules' => 'match[~\A[^\x00]*\z~]', 'serverOnly' => true];
    public const array EMAIL_WITHOUT_NULL_BYTE = ['field' => 'email', 'label' => 'Email'] + self::NO_NULL_BYTE;
    public const array PASSWORD_WITHOUT_NULL_BYTE = ['field' => 'password', 'label' => 'Password'] + self::NO_NULL_BYTE;
    public const array CONFIRMATION_WITHOUT_NULL_BYTE = [
        'field' => 'password_confirmation', 'label' => 'Password confirmation'
    ] + self::NO_NULL_BYTE;
    public const array CURRENT_PASSWORD_WITHOUT_NULL_BYTE = [
        'field' => 'current_password', 'label' => 'Current password'
    ] + self::NO_NULL_BYTE;
    public const array CREDENTIAL_COMPLETION = [
        self::USER_ID,
        self::CREDENTIAL,
        self::NEW_PASSWORD,
        self::PASSWORD_WITHOUT_NULL_BYTE,
        self::CONFIRMATION,
        self::CONFIRMATION_WITHOUT_NULL_BYTE
    ];
}
