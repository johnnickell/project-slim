<?php

declare(strict_types=1);

namespace App\Adapter\Console;

use Fight\AccessControl\Domain\AccessControl\Audit\SystemId;
use Fight\AccessControl\Domain\AccessControl\Bootstrap\Command\BootstrapSuperAdmin;
use Fight\AccessControl\Domain\AccessControl\User\UserId;
use Fight\Common\Application\Error\Exception\StateConflict;
use Fight\Common\Application\Messaging\Command\SynchronousCommandBus;
use Fight\Common\Domain\Value\Internet\EmailAddress;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

/**
 * Class BootstrapAdminCommand
 *
 * Prepares the first Super Admin from the trusted local console.
 */
final class BootstrapAdminCommand extends Command
{
    /**
     * Constructs BootstrapAdminCommand
     */
    public function __construct(private readonly SynchronousCommandBus $commandBus, private readonly SystemId $systemId)
    {
        parent::__construct('access:bootstrap:admin');
        $this->setDescription('Prepare the installation’s first User as a pending Super Admin')
            ->addUsage('EMAIL --confirm')
            ->addArgument('email', InputArgument::REQUIRED, 'Mailbox for the first Super Admin')
            ->addOption('confirm', null, InputOption::VALUE_NONE, 'Confirm initial account setup');
    }

    /**
     * Dispatches confirmed setup and prints the attempt ID before dispatch
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        if ($input->getOption('confirm') !== true) {
            $output->writeln('Super Admin bootstrap requires --confirm and one mailbox address.');

            return self::INVALID;
        }

        $address = $input->getArgument('email');
        if (
            !is_string($address) || strlen($address) > 254 || str_contains($address, '"')
            || filter_var($address, FILTER_VALIDATE_EMAIL) === false
        ) {
            $output->writeln('Enter a valid mailbox address.');

            return self::INVALID;
        }

        $email = EmailAddress::fromString(EmailAddress::fromString($address)->canonical());
        $userId = UserId::generate();
        $output->writeln('Bootstrap User ID: '.$userId->toString(), OutputInterface::VERBOSITY_SILENT);
        try {
            $this->commandBus->execute(new BootstrapSuperAdmin($this->systemId, $userId, $email));
        } catch (StateConflict) {
            $output->writeln('Bootstrap setup is closed. Check installation eligibility and the managed catalog.');

            return self::FAILURE;
        } catch (Throwable) {
            $output->writeln('Bootstrap may have committed. Inspect this attempt before retrying.');

            return self::FAILURE;
        }

        $output->writeln('Pending Super Admin prepared. Delivery is handled separately.');

        return self::SUCCESS;
    }
}
