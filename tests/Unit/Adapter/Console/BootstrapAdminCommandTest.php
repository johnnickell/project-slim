<?php

declare(strict_types=1);

namespace Tests\Unit\Adapter\Console;

use App\Adapter\Console\BootstrapAdminCommand;
use Fight\AccessControl\Domain\AccessControl\Audit\SystemId;
use Fight\AccessControl\Domain\AccessControl\Bootstrap\Command\BootstrapSuperAdmin;
use Fight\AccessControl\Domain\AccessControl\Bootstrap\Exception\BootstrapCommitUncertainException;
use Fight\Common\Application\Error\Exception\StateConflict;
use Fight\Common\Application\Messaging\Command\SynchronousCommandBus;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Input\ArgvInput;
use Symfony\Component\Console\Output\BufferedOutput;

/**
 * Class BootstrapAdminCommandTest
 */
final class BootstrapAdminCommandTest extends TestCase
{
    /**
     * Prints the original attempt ID before dispatch and reports only a supported outcome
     */
    #[DataProvider('setupResults')]
    public function testConfirmedSetupReportsItsSafeOutcome(string $result, int $status, string $message): void
    {
        $actor = SystemId::generate();
        $output = new BufferedOutput();
        $address = 'bootstrap-fixture@example.test';
        $commands = $this->createMock(SynchronousCommandBus::class);
        $commands->expects(self::once())->method('execute')->willReturnCallback(
            static function (BootstrapSuperAdmin $command) use ($actor, $output, $result): void {
                self::assertTrue($command->getSystemId()->equals($actor));
                self::assertSame('Bootstrap User ID: '.$command->getUserId()->toString().PHP_EOL, $output->fetch());
                if ($result === 'uncertain') {
                    throw new BootstrapCommitUncertainException($command->getUserId());
                }

                if ($result === 'refused') {
                    throw new StateConflict('Internal fixture diagnostic.');
                }
            }
        );
        $command = new BootstrapAdminCommand($commands, $actor);

        self::assertSame($status, $command->run(new ArgvInput(['./bin/console', $address, '--confirm']), $output));
        self::assertSame($message.PHP_EOL, $output->fetch());
    }

    /**
     * Supplies controlled synchronous command outcomes
     *
     * @return iterable<string, array{string, int, string}>
     */
    public static function setupResults(): iterable
    {
        yield 'committed' => ['ok', 0, 'Pending Super Admin prepared. Delivery is handled separately.'];
        yield 'refused' => [
            'refused', 1, 'Super Admin bootstrap refused. Check installation eligibility and the managed catalog.'
        ];
        yield 'uncertain' => ['uncertain', 1, 'Bootstrap may have committed. Inspect this attempt before retrying.'];
    }

    /**
     * Refuses input without reporting an attempt or dispatching writes
     *
     * @phpstan-param list<string> $arguments
     */
    #[DataProvider('refusedInput')]
    public function testInvalidInputDoesNotDispatch(array $arguments, string $message): void
    {
        $commands = $this->createMock(SynchronousCommandBus::class);
        $commands->expects(self::never())->method('execute');
        $output = new BufferedOutput();
        $command = new BootstrapAdminCommand($commands, SystemId::generate());

        self::assertSame(2, $command->run(new ArgvInput(['./bin/console', ...$arguments]), $output));
        self::assertSame($message.PHP_EOL, $output->fetch());
    }

    /**
     * Supplies unconfirmed and invalid mailbox input
     *
     * @return iterable<string, array{list<string>, string}>
     */
    public static function refusedInput(): iterable
    {
        yield 'unconfirmed' => [
            ['fixture@example.test'], 'Super Admin bootstrap requires --confirm and one mailbox address.'
        ];
        yield 'bad mailbox' => [['invalid-mailbox', '--confirm'], 'Enter a valid mailbox address.'];
    }
}
