<?php

declare(strict_types=1);

use App\Adapter\Http\Account\AccountResponder;
use App\Adapter\Http\Account\ChangePasswordAction;
use App\Adapter\Http\Account\CompletePasswordResetAction;
use App\Adapter\Http\Account\RequestPasswordResetAction;
use App\Adapter\Mail\Account\PasswordResetMail;
use App\Adapter\Persistence\Account\AccountSettings;
use App\Adapter\Persistence\Account\CapturedInvitationMail;
use App\Adapter\Persistence\Account\CurrentAccountPrincipal;
use App\Adapter\Persistence\Account\RandomPasswordResetCredential;
use App\Adapter\Persistence\Account\SodiumInvitationCipher;
use App\Adapter\Persistence\Account\SqliteAccountUnitOfWork;
use App\Adapter\Persistence\Account\SqlitePasswordResetGrants;
use App\Adapter\Persistence\Account\SqliteRefreshSessions;
use App\Adapter\Persistence\Account\SqliteUsers;
use App\Application\Account\AttemptPasswordResetDelivery;
use Fight\AccessControl\Application\AccessControl\PasswordResetGrant\CommandHandler\DeliverPasswordResetHandler;
use Fight\AccessControl\Application\AccessControl\PasswordResetGrant\CommandHandler\RequestPasswordResetHandler;
use Fight\AccessControl\Application\AccessControl\PasswordResetGrant\EventSubscriber\PasswordResetDeliverySubscriber;
use Fight\AccessControl\Application\AccessControl\PasswordResetGrant\Service\PasswordResetDeliveryCipher;
use Fight\AccessControl\Application\AccessControl\RefreshSession\Service\SessionRevocationService;
use Fight\AccessControl\Application\AccessControl\Timing\Service\Clock;
use Fight\AccessControl\Application\AccessControl\User\PasswordManagement;
use Fight\AccessControl\Domain\AccessControl\PasswordResetGrant\PasswordResetDeliveryId;
use Fight\AccessControl\Domain\AccessControl\User\PasswordHash;
use Fight\Common\Adapter\Messaging\Command\Sync\Routing\ServiceAwareCommandRouter;
use Fight\Common\Adapter\Messaging\Event\Sync\ServiceAwareEventDispatcher;
use Fight\Common\Application\Auth\Security\PasswordHasher;
use Fight\Common\Application\Auth\Security\PasswordValidator;
use Fight\Common\Application\Messaging\Command\CommandBus;
use Fight\Common\Application\Messaging\Event\EventDispatcher;
use Fight\Common\Application\Service\Container;

return static function (Container $container): void {
    $container->set(PasswordResetDeliveryCipher::class, static fn (Container $c): PasswordResetDeliveryCipher =>
        new SodiumInvitationCipher(hash_hkdf(
            'sha256', $c->get(AccountSettings::class)->deliveryKey, 32, 'slim/account/password-reset/v1'
        )));
    $container->set(PasswordResetMail::class, static fn (Container $c): PasswordResetMail => new PasswordResetMail(
        $c->get(SqlitePasswordResetGrants::class),
        $c->get(AccountSettings::class)->origin,
        static function (PasswordResetDeliveryId $id, string $email, #[SensitiveParameter] string $link): bool {
            $capture = getenv('ACCOUNT_MAIL_CAPTURE_DIR');
            if ($capture === false || getenv('MAILER_DSN') !== false) {
                return false;
            }

            return new CapturedInvitationMail(AccountSettings::privateDirectory($capture))->send($id, $email, $link);
        }
    ));
    $container->set(RequestPasswordResetHandler::class, static fn (Container $c): RequestPasswordResetHandler =>
        new RequestPasswordResetHandler(
            $c->get(SqliteUsers::class),
            $c->get(SqlitePasswordResetGrants::class),
            $c->get(SqliteAccountUnitOfWork::class),
            new RandomPasswordResetCredential(),
            $c->get(PasswordResetDeliveryCipher::class),
            $c->get(Clock::class),
            $c->get(EventDispatcher::class)
        ));
    $container->set(DeliverPasswordResetHandler::class, static fn (Container $c): DeliverPasswordResetHandler =>
        new DeliverPasswordResetHandler(
            $c->get(SqlitePasswordResetGrants::class),
            $c->get(SqliteAccountUnitOfWork::class),
            $c->get(PasswordResetDeliveryCipher::class),
            $c->get(PasswordResetMail::class),
            $c->get(Clock::class),
            $c->get(EventDispatcher::class),
            $c->get(SqliteUsers::class)
        ));
    $container->set(AttemptPasswordResetDelivery::class, static fn (Container $c): AttemptPasswordResetDelivery =>
        new AttemptPasswordResetDelivery(new PasswordResetDeliverySubscriber($c->get(CommandBus::class))));
    $container->set(RequestPasswordResetAction::class, static function (Container $c): RequestPasswordResetAction {
        /** @var ServiceAwareCommandRouter $router */
        $router = $c->get('messaging.command.router');
        foreach ([RequestPasswordResetHandler::class, DeliverPasswordResetHandler::class] as $handler) {
            $router->registerHandler($handler::commandRegistration(), $handler);
        }

        /** @var ServiceAwareEventDispatcher $events */
        $events = $c->get('messaging.event.dispatcher');
        $events->registerService(AttemptPasswordResetDelivery::class, AttemptPasswordResetDelivery::class);

        return new RequestPasswordResetAction($c->get(CommandBus::class), $c->get(AccountResponder::class));
    });

    $passwords = static fn (Container $c, SqliteAccountUnitOfWork $transaction): PasswordManagement =>
        new PasswordManagement(
            $c->get(SqliteUsers::class),
            $c->get(SqlitePasswordResetGrants::class),
            new SessionRevocationService($c->get(SqliteRefreshSessions::class)),
            $transaction,
            $c->get(Clock::class),
            $c->get(PasswordHasher::class),
            $c->get(PasswordValidator::class),
            PasswordHash::fromString($c->get(PasswordHasher::class)->hash(bin2hex(random_bytes(32)))),
            $c->get(EventDispatcher::class)
        );
    $container->set(CompletePasswordResetAction::class, static fn (Container $c): CompletePasswordResetAction =>
        new CompletePasswordResetAction($passwords($c, $c->get(SqliteAccountUnitOfWork::class)), $c->get(AccountResponder::class)));
    $container->set(ChangePasswordAction::class, static fn (Container $c): ChangePasswordAction => new ChangePasswordAction(
        $c->get(CurrentAccountPrincipal::class),
        static fn (Closure $admit): PasswordManagement =>
            $passwords($c, new SqliteAccountUnitOfWork($c->get('account.connection'), $admit)),
        $c->get(AccountResponder::class)
    ));
};
