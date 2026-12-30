<?php

declare(strict_types=1);

use App\Adapter\Mail\Account\InvitationMail;
use App\Adapter\Persistence\Account\AccountClock;
use App\Adapter\Persistence\Account\AccountSettings;
use App\Adapter\Persistence\Account\CapturedInvitationMail;
use App\Adapter\Persistence\Account\PostgresAccountUnitOfWork;
use App\Adapter\Persistence\Account\PostgresActivationGrants;
use App\Adapter\Persistence\Account\PostgresAuditEvidenceRepository;
use App\Adapter\Persistence\Account\PostgresFirstAdminClaim;
use App\Adapter\Persistence\Account\PostgresFirstAdminRole;
use App\Adapter\Persistence\Account\PostgresPasswordResetGrants;
use App\Adapter\Persistence\Account\PostgresRefreshSessions;
use App\Adapter\Persistence\Account\PostgresUsers;
use App\Adapter\Persistence\Account\RandomActivationCredential;
use App\Adapter\Persistence\Account\SodiumInvitationCipher;
use App\Application\Account\InviteFirstAdmin;
use Doctrine\DBAL\Connection;
use Fight\AccessControl\Application\AccessControl\ActivationGrant\CommandHandler\DeliverUserInvitationHandler;
use Fight\AccessControl\Application\AccessControl\CredentialDelivery\Service\CredentialDeliveryProvider;
use Fight\AccessControl\Application\AccessControl\Timing\Service\Clock;
use Fight\AccessControl\Domain\AccessControl\Audit\AuditEvidenceRepository;
use Fight\Common\Adapter\Messaging\Command\Sync\Routing\ServiceAwareCommandRouter;
use Fight\Common\Application\Mail\MailService;
use Fight\Common\Application\Messaging\Command\CommandBus;
use Fight\Common\Application\Messaging\Event\EventDispatcher;
use Fight\Common\Application\Service\Container;

return static function (Container $container): void {
    $container->set(AccountSettings::class, static fn (Container $c): AccountSettings =>
        AccountSettings::open(AccountSettings::privateDirectory($c['account.private_dir'])));
    $container->set(Clock::class, static fn (): Clock => new AccountClock());
    $container->set(AuditEvidenceRepository::class, static fn (Container $container): AuditEvidenceRepository =>
        new PostgresAuditEvidenceRepository($container->get(Connection::class)));
    $container->set(PostgresActivationGrants::class, static fn (Container $c): PostgresActivationGrants =>
        new PostgresActivationGrants($c->get(Connection::class)));
    $container->set(PostgresRefreshSessions::class, static fn (Container $c): PostgresRefreshSessions =>
        new PostgresRefreshSessions($c->get(Connection::class)));
    $container->set(PostgresFirstAdminRole::class, static fn (Container $c): PostgresFirstAdminRole =>
        new PostgresFirstAdminRole($c->get(Connection::class)));
    $container->set(PostgresPasswordResetGrants::class, static fn (Container $c): PostgresPasswordResetGrants =>
        new PostgresPasswordResetGrants($c->get(Connection::class)));
    $container->set(PostgresUsers::class, static fn (Container $c): PostgresUsers => new PostgresUsers(
        $c->get(Connection::class),
        $c->get(PostgresFirstAdminRole::class),
        $c->get(PostgresRefreshSessions::class),
        $c->get(PostgresPasswordResetGrants::class)
    ));
    $container->set(SodiumInvitationCipher::class, static fn (Container $c): SodiumInvitationCipher =>
        new SodiumInvitationCipher($c->get(AccountSettings::class)->deliveryKey));
    $container->set(CredentialDeliveryProvider::class, static function (Container $c): CredentialDeliveryProvider {
        $capture = getenv('ACCOUNT_MAIL_CAPTURE_DIR');
        $useCapture = InvitationMail::usesCapture(getenv('MAILER_DSN'), $capture);
        $grants = $c->get(PostgresActivationGrants::class);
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
            $c->get(PostgresActivationGrants::class),
            $c->get(PostgresAccountUnitOfWork::class),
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
            new PostgresFirstAdminClaim($c->get(Connection::class)),
            $c->get(PostgresAccountUnitOfWork::class),
            $c->get(PostgresUsers::class),
            $c->get(PostgresFirstAdminRole::class),
            $c->get(PostgresActivationGrants::class),
            new RandomActivationCredential(),
            $c->get(SodiumInvitationCipher::class),
            $c->get(Clock::class),
            $c->get(CommandBus::class)
        );
    });
};
