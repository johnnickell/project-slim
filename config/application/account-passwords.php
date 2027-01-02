<?php

declare(strict_types=1);

use App\Adapter\Http\Api\V1\Auth\ChangePasswordAction;
use App\Adapter\Http\Api\V1\Auth\CompletePasswordResetAction;
use App\Adapter\Http\Api\V1\Auth\RequestPasswordResetAction;
use App\Adapter\Http\Responder\Api\V1\Auth\AuthResponder;
use App\Adapter\Mail\Account\PasswordResetMail;
use App\Adapter\Persistence\Account\AccountSettings;
use App\Adapter\Persistence\Account\CapturedInvitationMail;
use App\Adapter\Persistence\Account\CurrentAccountPrincipal;
use App\Adapter\Persistence\Account\PostgresAccountUnitOfWork;
use App\Adapter\Persistence\Account\PostgresPasswordResetGrants;
use App\Adapter\Persistence\Account\PostgresRefreshSessions;
use App\Adapter\Persistence\Account\PostgresUsers;
use App\Adapter\Persistence\Account\RandomPasswordResetCredential;
use App\Adapter\Persistence\Account\SodiumInvitationCipher;
use App\Application\Account\AttemptPasswordResetDelivery;
use Fight\AccessControl\Application\AccessControl\PasswordResetGrant\CommandHandler\DeliverPasswordResetHandler;
use Fight\AccessControl\Application\AccessControl\PasswordResetGrant\CommandHandler\RequestPasswordResetHandler;
use Fight\AccessControl\Application\AccessControl\PasswordResetGrant\EventSubscriber\PasswordResetDeliverySubscriber;
use Fight\AccessControl\Application\AccessControl\PasswordResetGrant\Service\PasswordResetDeliveryCipher;
use Fight\AccessControl\Application\AccessControl\RefreshSession\Service\SessionRevocationService;
use Fight\AccessControl\Application\AccessControl\Timing\Service\Clock;
use Fight\AccessControl\Application\AccessControl\User\PasswordManagement;
use Fight\AccessControl\Domain\AccessControl\Audit\AuditEvidenceRepository;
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
    $container->set(PasswordResetDeliveryCipher::class, static fn (Container $container): PasswordResetDeliveryCipher =>
        new SodiumInvitationCipher(hash_hkdf(
            'sha256',
            $container->get(AccountSettings::class)->deliveryKey(),
            32,
            'slim/account/password-reset/v1'
        )));
    $container->set(PasswordResetMail::class, static fn (Container $container): PasswordResetMail =>
        new PasswordResetMail(
            $container->get(PostgresPasswordResetGrants::class),
            $container->get(AccountSettings::class)->origin(),
            static function (PasswordResetDeliveryId $id, string $email, #[SensitiveParameter] string $link): bool {
                $capture = getenv('ACCOUNT_MAIL_CAPTURE_DIR');
                if ($capture === false || getenv('MAILER_DSN') !== false) {
                    return false;
                }

                $mailCapture = new CapturedInvitationMail(AccountSettings::privateDirectory($capture));

                return $mailCapture->send($id, $email, $link);
            }
        ));
    $container->set(RequestPasswordResetHandler::class, static fn (Container $container): RequestPasswordResetHandler =>
        new RequestPasswordResetHandler(
            $container->get(PostgresUsers::class),
            $container->get(PostgresPasswordResetGrants::class),
            $container->get(PostgresAccountUnitOfWork::class),
            new RandomPasswordResetCredential(),
            $container->get(PasswordResetDeliveryCipher::class),
            $container->get(Clock::class),
            $container->get(EventDispatcher::class)
        ));
    $container->set(DeliverPasswordResetHandler::class, static fn (Container $container): DeliverPasswordResetHandler =>
        new DeliverPasswordResetHandler(
            $container->get(PostgresPasswordResetGrants::class),
            $container->get(PostgresAccountUnitOfWork::class),
            $container->get(PasswordResetDeliveryCipher::class),
            $container->get(PasswordResetMail::class),
            $container->get(Clock::class),
            $container->get(EventDispatcher::class),
            $container->get(PostgresUsers::class)
        ));
    $container->set(
        AttemptPasswordResetDelivery::class,
        static fn (Container $container): AttemptPasswordResetDelivery => new AttemptPasswordResetDelivery(
            new PasswordResetDeliverySubscriber($container->get(CommandBus::class))
        )
    );
    $container->set(RequestPasswordResetAction::class, static function (
        Container $container
    ): RequestPasswordResetAction {
        /** @var ServiceAwareCommandRouter $router */
        $router = $container->get('messaging.command.router');
        foreach ([RequestPasswordResetHandler::class, DeliverPasswordResetHandler::class] as $handler) {
            $router->registerHandler($handler::commandRegistration(), $handler);
        }

        /** @var ServiceAwareEventDispatcher $events */
        $events = $container->get('messaging.event.dispatcher');
        $events->registerService(AttemptPasswordResetDelivery::class, AttemptPasswordResetDelivery::class);

        return new RequestPasswordResetAction(
            $container->get(CommandBus::class),
            $container->get(AuthResponder::class)
        );
    });

    $passwords = static fn (Container $container, PostgresAccountUnitOfWork $transaction): PasswordManagement =>
        new PasswordManagement(
            $container->get(PostgresUsers::class),
            $container->get(PostgresPasswordResetGrants::class),
            new SessionRevocationService($container->get(PostgresRefreshSessions::class)),
            $transaction,
            $container->get(Clock::class),
            $container->get(PasswordHasher::class),
            $container->get(PasswordValidator::class),
            PasswordHash::fromString($container->get(PasswordHasher::class)->hash(bin2hex(random_bytes(32)))),
            $container->get(EventDispatcher::class),
            $container->get(AuditEvidenceRepository::class)
        );
    $container->set(CompletePasswordResetAction::class, static fn (Container $container): CompletePasswordResetAction =>
        new CompletePasswordResetAction(
            $passwords($container, $container->get(PostgresAccountUnitOfWork::class)),
            $container->get(AuthResponder::class)
        ));
    $container->set(ChangePasswordAction::class, static fn (Container $container): ChangePasswordAction =>
        new ChangePasswordAction(
            $container->get(CurrentAccountPrincipal::class),
            static fn (Closure $admit): PasswordManagement =>
                $passwords(
                    $container,
                    new PostgresAccountUnitOfWork($container->get(\Doctrine\DBAL\Connection::class), $admit)
                ),
            $container->get(AuthResponder::class)
        ));
};
