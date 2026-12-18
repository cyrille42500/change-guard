<?php

declare(strict_types=1);

namespace ChangeGuard\Command;

use ChangeGuard\Console\ConsoleText;
use ChangeGuard\Console\RouteComparisonRenderer;
use ChangeGuard\File\BaselineFileReader;
use ChangeGuard\File\FileOperationException;
use ChangeGuard\Routing\Comparison\RouteSnapshotComparator;
use ChangeGuard\Routing\Snapshot\InvalidRouteSnapshotException;
use ChangeGuard\Routing\Snapshot\RouteSnapshotCollector;
use ChangeGuard\Routing\Snapshot\RouteSnapshotJsonDecoder;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Console\Output\ConsoleOutputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'change-guard:check', description: 'Compare a trusted route snapshot baseline with the current routes')]
final class CheckCommand extends Command
{
    use InputErrorExit;

    public const int EXIT_OK = 0;
    public const int EXIT_BREAKING = 1;
    public const int EXIT_ERROR = 2;

    public function __construct(
        private readonly BaselineFileReader $reader,
        private readonly RouteSnapshotJsonDecoder $decoder,
        private readonly RouteSnapshotCollector $collector,
        private readonly RouteSnapshotComparator $comparator,
        private readonly RouteComparisonRenderer $renderer,
        private readonly string $environment,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('file', InputArgument::REQUIRED, 'Local path of the trusted baseline snapshot file')
            ->setHelp(<<<'HELP'
                The <info>%command.name%</info> command compares a trusted baseline snapshot, written by
                <info>change-guard:snapshot</info>, with the routes of the running application:

                  <info>APP_ENV=prod php %command.full_name% baseline.json</info>

                Run it in the same explicitly set environment as the snapshot. It exits 0 when no finding is
                breaking, 1 when at least one is, and 2 when its arguments or options are invalid, the baseline or the
                current routes cannot be read, or the report cannot be produced.
                HELP);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $this->inputAccepted();
        $file = $input->getArgument('file');
        \assert(\is_string($file));
        $errors = $output instanceof ConsoleOutputInterface ? $output->getErrorOutput() : $output;

        try {
            $baseline = $this->decoder->decode($this->reader->read($file));
        } catch (FileOperationException $exception) {
            $errors->writeln(\sprintf('<error>Error:</error> the baseline file %s %s.', ConsoleText::quote($file), ConsoleText::escape($exception->reason())), OutputInterface::VERBOSITY_QUIET);

            return self::EXIT_ERROR;
        } catch (InvalidRouteSnapshotException $exception) {
            // The message names the location and the reason, never a value read from the file.
            $errors->writeln(\sprintf('<error>Error:</error> the baseline file %s is refused. %s', ConsoleText::quote($file), ConsoleText::escape($exception->getMessage())), OutputInterface::VERBOSITY_QUIET);

            return self::EXIT_ERROR;
        }

        try {
            $current = $this->collector->collect();
        } catch (\Throwable $exception) {
            $errors->writeln('<error>Error:</error> the current routes cannot be collected: '.ConsoleText::escape($exception->getMessage()), OutputInterface::VERBOSITY_QUIET);

            return self::EXIT_ERROR;
        }

        // The report is rendered aside, so a failure leaves stdout empty and exits 2, never 1 as if breaking.
        try {
            $report = $this->comparator->compare($baseline, $current);
            $buffer = new BufferedOutput($output->getVerbosity(), $output->isDecorated(), clone $output->getFormatter());
            $buffer->writeln([
                \sprintf('Route contract check of baseline %s against environment %s', ConsoleText::quote($file), ConsoleText::quote($this->environment)),
                '',
            ]);
            $this->renderer->render($report, $buffer);
        } catch (\Throwable $exception) {
            $errors->writeln('<error>Error:</error> the comparison report cannot be produced: '.ConsoleText::escape($exception->getMessage()), OutputInterface::VERBOSITY_QUIET);

            return self::EXIT_ERROR;
        }

        // Publishing can fail part way (a closed pipe, a full disk): what reached stdout cannot be taken back, so the
        // run exits 2 and says so on stderr when stderr is a separate stream.
        try {
            $output->write($buffer->fetch(), false, OutputInterface::OUTPUT_RAW);
        } catch (\Throwable $exception) {
            if ($errors !== $output) {
                try {
                    $errors->writeln('<error>Error:</error> the comparison report cannot be written completely: '.ConsoleText::escape($exception->getMessage()), OutputInterface::VERBOSITY_QUIET);
                } catch (\Throwable) {
                    // Nothing more can be reported; the exit code still says the run failed.
                }
            }

            return self::EXIT_ERROR;
        }

        return $report->hasBreaking() ? self::EXIT_BREAKING : self::EXIT_OK;
    }
}
