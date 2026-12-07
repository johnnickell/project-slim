<?php

declare(strict_types=1);

use App\Adapter\Persistence\Account\AccountSettings;
use App\Adapter\Persistence\Account\RandomRefreshCredential;
use App\Adapter\Persistence\Account\SqliteAccountUnitOfWork;
use App\Adapter\Persistence\Account\SqliteActivationGrants;
use App\Adapter\Persistence\Account\SqliteLoginThrottle;
use App\Adapter\Persistence\Account\SqliteRefreshSessions;
use App\Adapter\Persistence\Account\SqliteUsers;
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
    $container->set(SqliteLoginThrottle::class, static fn (Container $c): SqliteLoginThrottle => SqliteLoginThrottle::forPreparedFile(
        $c['account.private_dir'].'/admission.sqlite',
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
        $c->get(SqliteUsers::class),
        $c->get(SqliteActivationGrants::class),
        $c->get(SqliteAccountUnitOfWork::class),
        $c->get(Clock::class),
        $c->get(SqliteLoginThrottle::class),
        $c->get(RefreshCredentialGenerator::class),
        $c->get(PasswordHasher::class),
        $c->get(PasswordValidator::class),
        $c->get(TokenIssuer::class),
        PasswordHash::fromString($c->get(PasswordHasher::class)->hash(bin2hex(random_bytes(32)))),
        $c->get(EventDispatcher::class)
    ));
    $container->set(SessionLifecycle::class, static fn (Container $c): SessionLifecycle => new SessionLifecycle(
        $c->get(SqliteUsers::class),
        $c->get(SqliteRefreshSessions::class),
        new SessionRevocationService($c->get(SqliteRefreshSessions::class)),
        $c->get(SqliteAccountUnitOfWork::class),
        $c->get(Clock::class),
        $c->get(RefreshCredentialGenerator::class),
        $c->get(TokenIssuer::class),
        $c->get(AuthenticationTokenPolicy::class),
        $c->get(EventDispatcher::class)
    ));
};
