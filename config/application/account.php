<?php

declare(strict_types=1);

use App\Adapter\Persistence\Account\AccountClock;
use App\Adapter\Persistence\Account\AccountDatabase;
use App\Adapter\Persistence\Account\AccountSettings;
use App\Adapter\Persistence\Account\CapturedInvitationMail;
use App\Adapter\Persistence\Account\RandomActivationCredential;
use App\Adapter\Persistence\Account\SodiumInvitationCipher;
use App\Adapter\Persistence\Account\SqliteAccountUnitOfWork;
use App\Adapter\Persistence\Account\SqliteActivationGrants;
use App\Adapter\Persistence\Account\SqliteFirstAdminClaim;
use App\Adapter\Persistence\Account\SqliteFirstAdminRole;
use App\Adapter\Persistence\Account\SqliteRefreshSessions;
use App\Adapter\Persistence\Account\SqliteUsers;
use App\Application\Account\InviteFirstAdmin;
use Doctrine\DBAL\Connection;
use Fight\AccessControl\Application\AccessControl\ActivationGrant\CommandHandler\DeliverUserInvitationHandler;
use Fight\AccessControl\Application\AccessControl\Timing\Service\Clock;
use Fight\Common\Adapter\Messaging\Command\Sync\Routing\ServiceAwareCommandRouter;
use Fight\Common\Application\Messaging\Command\CommandBus;
use Fight\Common\Application\Messaging\Event\EventDispatcher;
use Fight\Common\Application\Service\Container;

return static function (Container $container): void {
    $container->set(AccountSettings::class, static fn (Container $c): AccountSettings =>
        AccountSettings::open($c['account.private_dir']));
    $container->set('account.connection', static fn (Container $c): Connection =>
        new AccountDatabase($c['account.private_dir'].'/account.sqlite')->open());
    $container->set(Clock::class, static fn (): Clock => new AccountClock());
    $container->set(SqliteAccountUnitOfWork::class, static fn (Container $c): SqliteAccountUnitOfWork =>
        new SqliteAccountUnitOfWork($c->get('account.connection')));
    $container->set(SqliteActivationGrants::class, static fn (Container $c): SqliteActivationGrants =>
        new SqliteActivationGrants($c->get('account.connection')));
    $container->set(SqliteRefreshSessions::class, static fn (Container $c): SqliteRefreshSessions =>
        new SqliteRefreshSessions($c->get('account.connection')));
    $container->set(SqliteFirstAdminRole::class, static fn (Container $c): SqliteFirstAdminRole =>
        new SqliteFirstAdminRole($c->get('account.connection')));
    $container->set(SqliteUsers::class, static fn (Container $c): SqliteUsers => new SqliteUsers(
        $c->get('account.connection'),
        $c->get(SqliteFirstAdminRole::class),
        $c->get(SqliteRefreshSessions::class)
    ));
    $container->set(SodiumInvitationCipher::class, static fn (Container $c): SodiumInvitationCipher =>
        new SodiumInvitationCipher($c->get(AccountSettings::class)->deliveryKey));
    $container->set(DeliverUserInvitationHandler::class, static fn (Container $c): DeliverUserInvitationHandler =>
        new DeliverUserInvitationHandler(
            $c->get(SqliteActivationGrants::class),
            $c->get(SqliteAccountUnitOfWork::class),
            $c->get(SodiumInvitationCipher::class),
            new CapturedInvitationMail(
                $c->get(SqliteActivationGrants::class),
                $c['account.private_dir'].'/mail',
                $c->get(AccountSettings::class)->origin
            ),
            $c->get(Clock::class),
            $c->get(EventDispatcher::class)
        ));
    $container->set(InviteFirstAdmin::class, static function (Container $c): InviteFirstAdmin {
        /** @var ServiceAwareCommandRouter $router */
        $router = $c->get('messaging.command.router');
        $router->registerHandler(DeliverUserInvitationHandler::commandRegistration(), DeliverUserInvitationHandler::class);

        return new InviteFirstAdmin(
            new SqliteFirstAdminClaim($c->get('account.connection')),
            $c->get(SqliteAccountUnitOfWork::class),
            $c->get(SqliteUsers::class),
            $c->get(SqliteFirstAdminRole::class),
            $c->get(SqliteActivationGrants::class),
            new RandomActivationCredential(),
            $c->get(SodiumInvitationCipher::class),
            $c->get(Clock::class),
            $c->get(CommandBus::class)
        );
    });
};
