<?php

declare(strict_types=1);

use App\Adapter\Mail\Account\InvitationMail;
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
use App\Adapter\Persistence\Account\SqlitePasswordResetGrants;
use App\Adapter\Persistence\Account\SqliteRefreshSessions;
use App\Adapter\Persistence\Account\SqliteUsers;
use App\Application\Account\InviteFirstAdmin;
use Doctrine\DBAL\Connection;
use Fight\AccessControl\Application\AccessControl\ActivationGrant\CommandHandler\DeliverUserInvitationHandler;
use Fight\AccessControl\Application\AccessControl\CredentialDelivery\Service\CredentialDeliveryProvider;
use Fight\AccessControl\Application\AccessControl\Timing\Service\Clock;
use Fight\Common\Adapter\Messaging\Command\Sync\Routing\ServiceAwareCommandRouter;
use Fight\Common\Application\Mail\MailService;
use Fight\Common\Application\Messaging\Command\CommandBus;
use Fight\Common\Application\Messaging\Event\EventDispatcher;
use Fight\Common\Application\Service\Container;

return static function (Container $container): void {
    $container->set(AccountSettings::class, static fn (Container $c): AccountSettings =>
        AccountSettings::open(AccountSettings::privateDirectory($c['account.private_dir'])));
    $container->set(AccountDatabase::class, static fn (Container $c): AccountDatabase =>
        AccountDatabase::configured($c['account.database_url'], $c['account.private_dir']));
    $container->set('account.connection', static fn (Container $c): Connection => $c->get(AccountDatabase::class)->open());
    $container->set(Clock::class, static fn (): Clock => new AccountClock());
    $container->set(SqliteAccountUnitOfWork::class, static fn (Container $c): SqliteAccountUnitOfWork =>
        new SqliteAccountUnitOfWork($c->get('account.connection')));
    $container->set(SqliteActivationGrants::class, static fn (Container $c): SqliteActivationGrants =>
        new SqliteActivationGrants($c->get('account.connection')));
    $container->set(SqliteRefreshSessions::class, static fn (Container $c): SqliteRefreshSessions =>
        new SqliteRefreshSessions($c->get('account.connection')));
    $container->set(SqliteFirstAdminRole::class, static fn (Container $c): SqliteFirstAdminRole =>
        new SqliteFirstAdminRole($c->get('account.connection')));
    $container->set(SqlitePasswordResetGrants::class, static fn (Container $c): SqlitePasswordResetGrants =>
        new SqlitePasswordResetGrants($c->get('account.connection')));
    $container->set(SqliteUsers::class, static fn (Container $c): SqliteUsers => new SqliteUsers(
        $c->get('account.connection'),
        $c->get(SqliteFirstAdminRole::class),
        $c->get(SqliteRefreshSessions::class),
        $c->get(SqlitePasswordResetGrants::class)
    ));
    $container->set(SodiumInvitationCipher::class, static fn (Container $c): SodiumInvitationCipher =>
        new SodiumInvitationCipher($c->get(AccountSettings::class)->deliveryKey));
    $container->set(CredentialDeliveryProvider::class, static function (Container $c): CredentialDeliveryProvider {
        $capture = getenv('ACCOUNT_MAIL_CAPTURE_DIR');
        $useCapture = InvitationMail::usesCapture(getenv('MAILER_DSN'), $capture);
        $grants = $c->get(SqliteActivationGrants::class);
        $origin = $c->get(AccountSettings::class)->origin;
        if ($useCapture && $capture !== false) {
            $sink = new CapturedInvitationMail(AccountSettings::privateDirectory($capture));

            return new InvitationMail($grants, $origin, $sink->send(...));
        }

        try {
            $mailer = $c->get(MailService::class);
        } catch (Throwable) {
            throw new RuntimeException('The configured invitation mail transport is unavailable.');
        }

        return InvitationMail::throughMailer($grants, $origin, $mailer, getenv('ACCOUNT_MAIL_FROM'));
    });
    $container->set(DeliverUserInvitationHandler::class, static fn (Container $c): DeliverUserInvitationHandler =>
        new DeliverUserInvitationHandler(
            $c->get(SqliteActivationGrants::class),
            $c->get(SqliteAccountUnitOfWork::class),
            $c->get(SodiumInvitationCipher::class),
            $c->get(CredentialDeliveryProvider::class),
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
