<?php

declare(strict_types=1);

namespace App\Adapter\Http\Account;

/**
 * Class AccountBodyRules
 */
final class AccountBodyRules
{
    public const array EMAIL = [
        'field' => 'email',
        'label' => 'Email',
        'rules' => self::TEXT.'|min_length[1]|max_length[254]'.self::NO_NULL_BYTE
    ];
    public const array LOGIN_PASSWORD = [
        'field' => 'password',
        'label' => 'Password',
        'rules' => self::TEXT.'|min_length[1]|max_length[128]'.self::NO_NULL_BYTE
    ];
    public const array REMEMBER = ['field' => 'remember', 'label' => 'Remember', 'rules' => 'required|type[bool]'];
    public const array USER_ID = [
        'field' => 'user_id',
        'label' => 'User ID',
        'rules' => self::TEXT.'|match[~\A[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z~]'
    ];
    public const array CREDENTIAL = [
        'field' => 'credential',
        'label' => 'Credential',
        'rules' => self::TEXT.'|match[~\A[0-9a-f]{64}\z~]'
    ];
    public const array NEW_PASSWORD = [
        'field' => 'password',
        'label' => 'Password',
        'rules' => self::TEXT.'|min_length[12]|max_length[128]'.self::NO_NULL_BYTE
    ];
    public const array CONFIRMATION = [
        'field' => 'password_confirmation',
        'label' => 'Password confirmation',
        'rules' => self::TEXT.'|min_length[12]|max_length[128]|same[password]'.self::NO_NULL_BYTE
    ];
    public const array CURRENT_PASSWORD = [
        'field' => 'current_password',
        'label' => 'Current password',
        'rules' => self::TEXT.'|min_length[1]|max_length[128]'.self::NO_NULL_BYTE
    ];
    public const array CREDENTIAL_COMPLETION = [
        self::USER_ID,
        self::CREDENTIAL,
        self::NEW_PASSWORD,
        self::CONFIRMATION
    ];

    private const string TEXT = 'required|type[string]';
    private const string NO_NULL_BYTE = '|match[~\A[^\x00]*\z~]';
}
