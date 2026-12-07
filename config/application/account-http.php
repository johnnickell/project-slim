<?php

declare(strict_types=1);

use App\Adapter\Http\Account\AccountMutationGuard;
use App\Adapter\Http\Account\AccountResponder;
use App\Adapter\Http\Account\AccountTransport;
use App\Adapter\Http\Account\ActivateAction;
use App\Adapter\Http\Account\BrowserCsrf;
use App\Adapter\Http\Account\CsrfAction;
use App\Adapter\Http\Account\CurrentPrincipalAction;
use App\Adapter\Http\Account\LoginAction;
use App\Adapter\Http\Account\LogoutAction;
use App\Adapter\Http\Account\RefreshAction;
use App\Adapter\Http\Account\ValidationAction;
use App\Adapter\Persistence\Account\AccountDatabase;
use App\Adapter\Persistence\Account\AccountSettings;
use App\Adapter\Persistence\Account\CurrentAccountPrincipal;
use App\Adapter\Persistence\Account\SqliteFirstAdminRole;
use App\Adapter\Persistence\Account\SqliteLoginThrottle;
use App\Adapter\Persistence\Account\SqliteRefreshSessions;
use App\Adapter\Persistence\Account\SqliteUsers;
use Fight\AccessControl\Application\AccessControl\RefreshSession\SessionLifecycle;
use Fight\AccessControl\Application\AccessControl\Timing\Service\Clock;
use Fight\AccessControl\Application\AccessControl\User\Authentication\UserAuthentication;
use Fight\Common\Adapter\Http\Psr17\JSendResponseFactory;
use Fight\Common\Application\Service\Container;

return static function (Container $container): void {
    $container->set(AccountTransport::class, static fn (Container $c): AccountTransport => new AccountTransport(
        static function () use ($c): ?string {
            try {
                return $c['account.database_url'] !== false
                    && $c->get(AccountDatabase::class)->exists()
                    && is_file($c['account.private_dir'].'/settings.json')
                    && is_file($c['account.private_dir'].'/admission.sqlite') ? $c->get(AccountSettings::class)->origin : null;
            } catch (RuntimeException | InvalidArgumentException | JsonException) {
                // Invalid account resources disable account transport, not the public workspace.
                return null;
            }
        },
        static fn (): array => is_file('/.dockerenv') ? (gethostbynamel('fight-preview-relay') ?: []) : []
    ));
    $container->set(BrowserCsrf::class, static fn (Container $c): BrowserCsrf => new BrowserCsrf(
        hash_hkdf('sha256', $c->get(AccountSettings::class)->tokenKey, 32, 'slim/account/csrf/v1'),
        $c->get(Clock::class)
    ));
    $container->set(AccountResponder::class, static fn (Container $c): AccountResponder =>
        new AccountResponder($c->get(JSendResponseFactory::class)));
    foreach (['activate', 'login', 'refresh', 'logout', 'password-reset', 'password-reset/complete'] as $operation) {
        $container->set('account.guard.'.$operation, static fn (Container $c): AccountMutationGuard =>
            new AccountMutationGuard($c->get(BrowserCsrf::class), $c->get(SqliteLoginThrottle::class), $operation));
    }
    // The released client authorizes this operation only with a live Bearer token, not cookies.
    $container->set('account.guard.password/change', static fn (Container $c): AccountMutationGuard =>
        new AccountMutationGuard($c->get(BrowserCsrf::class), $c->get(SqliteLoginThrottle::class), 'password/change', false));
    $container->set(ActivateAction::class, static fn (Container $c): ActivateAction =>
        new ActivateAction($c->get(UserAuthentication::class), $c->get(AccountResponder::class)));
    $container->set(LoginAction::class, static fn (Container $c): LoginAction =>
        new LoginAction($c->get(UserAuthentication::class), $c->get(AccountResponder::class)));
    $container->set(RefreshAction::class, static fn (Container $c): RefreshAction =>
        new RefreshAction($c->get(SessionLifecycle::class), $c->get(AccountResponder::class)));
    $container->set(LogoutAction::class, static fn (Container $c): LogoutAction =>
        new LogoutAction($c->get(SessionLifecycle::class), $c->get(AccountResponder::class)));
    $container->set(CsrfAction::class, static fn (Container $c): CsrfAction =>
        new CsrfAction($c->get(BrowserCsrf::class), $c->get(AccountResponder::class)));
    $container->set(ValidationAction::class, static fn (Container $c): ValidationAction =>
        new ValidationAction($c->get(AccountResponder::class)));
    $container->set(CurrentAccountPrincipal::class, static fn (Container $c): CurrentAccountPrincipal =>
        new CurrentAccountPrincipal(
            $c->get('account.jwt_decoder'),
            $c->get(Clock::class),
            $c->get('account.connection'),
            $c->get(SqliteUsers::class),
            $c->get(SqliteRefreshSessions::class),
            $c->get(SqliteFirstAdminRole::class)
        ));
    $container->set(CurrentPrincipalAction::class, static fn (Container $c): CurrentPrincipalAction =>
        new CurrentPrincipalAction($c->get(CurrentAccountPrincipal::class), $c->get(AccountResponder::class)));
};
