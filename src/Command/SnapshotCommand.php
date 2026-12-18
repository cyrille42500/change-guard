<?php

declare(strict_types=1);

namespace ChangeGuard\Command;

use ChangeGuard\Console\ConsoleText;
use ChangeGuard\File\AtomicFileWriter;
use ChangeGuard\File\BaselineFileReader;
use ChangeGuard\File\FileOperationException;
use ChangeGuard\Routing\Snapshot\RouteSnapshotCollector;
use ChangeGuard\Routing\Snapshot\RouteSnapshotJsonEncoder;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\ConsoleOutputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'change-guard:snapshot', description: 'Write the current routes to a route snapshot file')]
final class SnapshotCommand extends Command
{
    use InputErrorExit;

    public const int EXIT_OK = 0;
    public const int EXIT_ERROR = 2;

    /**
     * @param int $maxBytes largest snapshot written, in bytes: by default the largest baseline change-guard:check reads
     *
     * @internal the $maxBytes argument is for tests only
     */
    public function __construct(
        private readonly RouteSnapshotCollector $collector,
        private readonly RouteSnapshotJsonEncoder $encoder,
        private readonly AtomicFileWriter $writer,
        private readonly int $maxBytes = BaselineFileReader::MAX_BYTES,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('file', InputArgument::REQUIRED, 'Local path of the snapshot file to write; an existing file is replaced')
            ->setHelp(<<<'HELP'
                The <info>%command.name%</info> command records the routes of the running application as a
                version 1 route snapshot, replacing the file in one step:

                  <info>APP_ENV=prod php %command.full_name% baseline.json</info>

                Run it in the same explicitly set environment as <info>change-guard:check</info>.
                It exits 0 when the file is written and 2 on any error, leaving any previous file unchanged; a snapshot
                larger than the baseline limit (16 MiB) that change-guard:check reads is not written.
                HELP);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $this->inputAccepted();
        $file = $input->getArgument('file');
        \assert(\is_string($file));
        $errors = $output instanceof ConsoleOutputInterface ? $output->getErrorOutput() : $output;

        try {
            $snapshot = $this->collector->collect();
        } catch (\Throwable $exception) {
            $errors->writeln('<error>Error:</error> the current routes cannot be collected: '.ConsoleText::escape($exception->getMessage()), OutputInterface::VERBOSITY_QUIET);

            return self::EXIT_ERROR;
        }

        try {
            $json = $this->encoder->encode($snapshot);
        } catch (\JsonException) {
            $errors->writeln('<error>Error:</error> the current routes cannot be encoded: a route or alias name, path, alias target or controller identifier is not valid UTF-8.', OutputInterface::VERBOSITY_QUIET);

            return self::EXIT_ERROR;
        }

        // A larger file would be refused by change-guard:check, so it is not written at all.
        if (\strlen($json) > $this->maxBytes) {
            $errors->writeln(\sprintf('<error>Error:</error> the snapshot file %s cannot be written: the snapshot takes %d bytes, more than the %d-byte limit of a baseline.', ConsoleText::quote($file), \strlen($json), $this->maxBytes), OutputInterface::VERBOSITY_QUIET);

            return self::EXIT_ERROR;
        }

        try {
            $this->writer->write($file, $json);
        } catch (FileOperationException $exception) {
            $errors->writeln(\sprintf('<error>Error:</error> the snapshot file %s %s.', ConsoleText::quote($file), ConsoleText::escape($exception->reason())), OutputInterface::VERBOSITY_QUIET);

            return self::EXIT_ERROR;
        }

        // The file is already in place: a confirmation that cannot be printed still fails the run, as the caller
        // cannot tell it succeeded, and stderr says the file was written.
        try {
            $output->writeln(\sprintf(
                'Route snapshot written to %s: %d %s, %d %s.',
                ConsoleText::quote($file),
                \count($snapshot->routes),
                1 === \count($snapshot->routes) ? 'route' : 'routes',
                \count($snapshot->aliases),
                1 === \count($snapshot->aliases) ? 'alias' : 'aliases',
            ));
        } catch (\Throwable $exception) {
            if ($errors !== $output) {
                try {
                    $errors->writeln(\sprintf('<error>Error:</error> the snapshot file %s was written, but the confirmation cannot be printed: %s', ConsoleText::quote($file), ConsoleText::escape($exception->getMessage())), OutputInterface::VERBOSITY_QUIET);
                } catch (\Throwable) {
                    // Nothing more can be reported; the exit code still says the run failed.
                }
            }

            return self::EXIT_ERROR;
        }

        return self::EXIT_OK;
    }
}
