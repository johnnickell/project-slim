<?php

declare(strict_types=1);

use App\Adapter\Persistence\Account\AccountDatabase;
use App\Adapter\Persistence\Account\AccountSettings;
use App\Adapter\Persistence\Account\RandomRefreshCredential;
use App\Adapter\Persistence\Account\PostgresAccountUnitOfWork;
use App\Adapter\Persistence\Account\PostgresActivationGrants;
use App\Adapter\Persistence\Account\PostgresLoginThrottle;
use App\Adapter\Persistence\Account\PostgresRefreshSessions;
use App\Adapter\Persistence\Account\PostgresUsers;
use Fight\AccessControl\Application\AccessControl\RefreshSession\Service\RefreshCredentialGenerator;
use Fight\AccessControl\Application\AccessControl\RefreshSession\Service\SessionRevocationService;
use Fight\AccessControl\Application\AccessControl\RefreshSession\SessionLifecycle;
use Fight\AccessControl\Application\AccessControl\Timing\Service\Clock;
use Fight\AccessControl\Application\AccessControl\User\Authentication\TokenIssuer;
use Fight\AccessControl\Application\AccessControl\User\Authentication\UserAuthentication;
use Fight\AccessControl\Application\AccessControl\User\Security\AuthenticationTokenPolicy;
use Fight\AccessControl\Domain\AccessControl\User\PasswordHash;
use Fight\Common\Adapter\Auth\Security\JwtDecoder;
use Fight\Common\Adapter\Auth\Security\JwtEncoder;
use Fight\Common\Application\Auth\Security\PasswordHasher;
use Fight\Common\Application\Auth\Security\PasswordValidator;
use Fight\Common\Application\Messaging\Event\EventDispatcher;
use Fight\Common\Application\Service\Container;

return static function (Container $container): void {
    $container->set('account.jwt_key', static fn (Container $c): string => bin2hex(hash_hkdf(
        'sha256', $c->get(AccountSettings::class)->tokenKey, 32, 'slim/account/access-token/v1'
    )));
    $container->set('account.jwt_decoder', static fn (Container $c): JwtDecoder =>
        new JwtDecoder($c->get('account.jwt_key')));
    $container->set(PostgresLoginThrottle::class, static fn (Container $c): PostgresLoginThrottle => new PostgresLoginThrottle(
        $c->get(AccountDatabase::class)->open(...),
        hash_hkdf('sha256', $c->get(AccountSettings::class)->tokenKey, 32, 'slim/account/admission/v1'),
        $c->get(Clock::class)
    ));
    $container->set(RefreshCredentialGenerator::class, static fn (): RefreshCredentialGenerator => new RandomRefreshCredential());
    $container->set(AuthenticationTokenPolicy::class, static fn (): AuthenticationTokenPolicy =>
        new AuthenticationTokenPolicy(
            new DateInterval('PT15M'),
            new DateInterval('P1D'),
            new DateInterval('P2D'),
            new DateInterval('P30D'),
            new DateInterval('P1Y'),
            new DateInterval('PT5S')
        ));
    $container->set(TokenIssuer::class, static fn (Container $c): TokenIssuer => new TokenIssuer(
        new JwtEncoder($c->get('account.jwt_key')),
        $c->get(AuthenticationTokenPolicy::class)
    ));
    $container->set(UserAuthentication::class, static fn (Container $c): UserAuthentication => new UserAuthentication(
        $c->get(PostgresUsers::class),
        $c->get(PostgresActivationGrants::class),
        $c->get(PostgresAccountUnitOfWork::class),
        $c->get(Clock::class),
        $c->get(PostgresLoginThrottle::class),
        $c->get(RefreshCredentialGenerator::class),
        $c->get(PasswordHasher::class),
        $c->get(PasswordValidator::class),
        $c->get(TokenIssuer::class),
        PasswordHash::fromString($c->get(PasswordHasher::class)->hash(bin2hex(random_bytes(32)))),
        $c->get(EventDispatcher::class)
    ));
    $container->set(SessionLifecycle::class, static fn (Container $c): SessionLifecycle => new SessionLifecycle(
        $c->get(PostgresUsers::class),
        $c->get(PostgresRefreshSessions::class),
        new SessionRevocationService($c->get(PostgresRefreshSessions::class)),
        $c->get(PostgresAccountUnitOfWork::class),
        $c->get(Clock::class),
        $c->get(RefreshCredentialGenerator::class),
        $c->get(TokenIssuer::class),
        $c->get(AuthenticationTokenPolicy::class),
        $c->get(EventDispatcher::class)
    ));
};
