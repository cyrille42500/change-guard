<?php

declare(strict_types=1);

namespace ChangeGuard\Tests\Unit\Command;

use ChangeGuard\Command\InputErrorExit;
use ChangeGuard\Console\ConsoleText;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Exception\RuntimeException as ConsoleRuntimeException;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Console\Output\OutputInterface;

#[CoversTrait(InputErrorExit::class)]
#[UsesClass(ConsoleText::class)]
final class InputErrorExitTest extends TestCase
{
    public function testConsoleExceptionFromExecutionIsRethrownAndTheNextInputErrorStillExitsTwo(): void
    {
        $command = new class('change-guard:fixture') extends Command {
            use InputErrorExit;

            protected function configure(): void
            {
                $this->addArgument('file', InputArgument::REQUIRED);
            }

            protected function execute(InputInterface $input, OutputInterface $output): int
            {
                $this->inputAccepted();

                throw new ConsoleRuntimeException('Raised while executing.');
            }
        };

        try {
            $command->run(new ArrayInput(['file' => 'baseline.json']), new BufferedOutput());
            self::fail('The console exception raised while executing was not rethrown.');
        } catch (ConsoleRuntimeException $exception) {
            self::assertSame('Raised while executing.', $exception->getMessage());
        }

        $output = new BufferedOutput(OutputInterface::VERBOSITY_QUIET);
        self::assertSame(2, $command->run(new ArrayInput([]), $output));
        self::assertSame("Error: Not enough arguments (missing: \"file\").\nUsage: change-guard:fixture <file>\n", $output->fetch());
    }
}
