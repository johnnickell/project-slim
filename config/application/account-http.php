<?php

declare(strict_types=1);

use App\Adapter\Http\Account\AccountActionSecurity;
use App\Adapter\Http\Account\AccountMutationGuard;
use App\Adapter\Http\Account\AccountTransport;
use App\Adapter\Http\Account\BrowserCsrf;
use App\Adapter\Http\Api\V1\Auth\ActivateAction;
use App\Adapter\Http\Api\V1\Auth\CsrfAction;
use App\Adapter\Http\Api\V1\Auth\LoginAction;
use App\Adapter\Http\Api\V1\Auth\LogoutAction;
use App\Adapter\Http\Api\V1\Auth\RefreshAction;
use App\Adapter\Http\Api\V1\Me\CurrentPrincipalAction;
use App\Adapter\Http\Api\V1\Validation\ValidationAction;
use App\Adapter\Http\Responder\Api\V1\AccountResponder;
use App\Adapter\Http\Responder\Api\V1\Auth\AuthResponder;
use App\Adapter\Http\Responder\Api\V1\Validation\ValidationResponder;
use App\Adapter\Persistence\Account\AccountSettings;
use App\Adapter\Persistence\Account\CurrentAccountPrincipal;
use App\Adapter\Persistence\Account\PostgresFirstAdminRole;
use App\Adapter\Persistence\Account\PostgresLoginThrottle;
use App\Adapter\Persistence\Account\PostgresRefreshSessions;
use App\Adapter\Persistence\Account\PostgresUsers;
use Doctrine\DBAL\Connection;
use Fight\AccessControl\Application\AccessControl\RefreshSession\SessionLifecycle;
use Fight\AccessControl\Application\AccessControl\Timing\Service\Clock;
use Fight\AccessControl\Application\AccessControl\User\Authentication\UserAuthentication;
use Fight\Common\Adapter\Http\Psr17\JSendResponseFactory;
use Fight\Common\Application\Service\Container;

return static function (Container $container): void {
    $container->set(AccountTransport::class, static fn (Container $container): AccountTransport => new AccountTransport(
        static function () use ($container): ?string {
            try {
                $settings = $container->get(AccountSettings::class);
                $container->get(Connection::class);

                return $settings->origin;
            } catch (RuntimeException | InvalidArgumentException | JsonException) {
                // Invalid account resources disable account transport, not the public workspace.
                return null;
            }
        },
        static fn (): array => is_file('/.dockerenv') ? (gethostbynamel('fight-preview-relay') ?: []) : []
    ));
    $container->set(BrowserCsrf::class, static fn (Container $container): BrowserCsrf => new BrowserCsrf(
        hash_hkdf('sha256', $container->get(AccountSettings::class)->tokenKey, 32, 'slim/account/csrf/v1'),
        $container->get(Clock::class)
    ));
    $container->set(AccountResponder::class, static fn (Container $container): AccountResponder =>
        new AccountResponder($container->get(JSendResponseFactory::class)));
    foreach (['activate', 'login', 'refresh', 'logout', 'password-reset', 'password-reset/complete'] as $operation) {
        $container->set('account.guard.'.$operation, static fn (Container $container): AccountMutationGuard =>
            new AccountMutationGuard(
                $container->get(BrowserCsrf::class),
                $container->get(PostgresLoginThrottle::class),
                $operation
            ));
    }
    // The released client authorizes this operation only with a live Bearer token, not cookies.
    $container->set('account.guard.password/change', static fn (Container $container): AccountMutationGuard =>
        new AccountMutationGuard(
            $container->get(BrowserCsrf::class),
            $container->get(PostgresLoginThrottle::class),
            'password/change',
            false
        ));
    $container->set(AuthResponder::class, static fn (Container $container): AuthResponder => new AuthResponder(
        $container->get(AccountResponder::class),
        $container->get(JSendResponseFactory::class)
    ));
    $container->set(ValidationResponder::class, static fn (Container $container): ValidationResponder =>
        new ValidationResponder($container->get(AccountResponder::class)));
    $container->set(ActivateAction::class, static fn (Container $container): ActivateAction =>
        new ActivateAction($container->get(UserAuthentication::class), $container->get(AuthResponder::class)));
    $container->set(LoginAction::class, static fn (Container $container): LoginAction =>
        new LoginAction($container->get(UserAuthentication::class), $container->get(AuthResponder::class)));
    $container->set(RefreshAction::class, static fn (Container $container): RefreshAction =>
        new RefreshAction($container->get(SessionLifecycle::class), $container->get(AuthResponder::class)));
    $container->set(LogoutAction::class, static fn (Container $container): LogoutAction =>
        new LogoutAction($container->get(SessionLifecycle::class), $container->get(AuthResponder::class)));
    $container->set(CsrfAction::class, static fn (Container $container): CsrfAction =>
        new CsrfAction($container->get(BrowserCsrf::class), $container->get(AuthResponder::class)));
    $container->set(ValidationAction::class, static fn (Container $container): ValidationAction =>
        new ValidationAction($container->get(ValidationResponder::class)));
    $container->set(CurrentAccountPrincipal::class, static fn (Container $container): CurrentAccountPrincipal =>
        new CurrentAccountPrincipal(
            $container->get('account.jwt_decoder'),
            $container->get(Clock::class),
            $container->get(Connection::class),
            $container->get(PostgresUsers::class),
            $container->get(PostgresRefreshSessions::class),
            $container->get(PostgresFirstAdminRole::class)
        ));
    $container->set(AccountActionSecurity::class, static fn (Container $container): AccountActionSecurity =>
        new AccountActionSecurity($container->get(CurrentAccountPrincipal::class)));
    $container->set(CurrentPrincipalAction::class, static fn (Container $container): CurrentPrincipalAction =>
        new CurrentPrincipalAction(
            $container->get(CurrentAccountPrincipal::class),
            $container->get(AccountResponder::class)
        ));
};
