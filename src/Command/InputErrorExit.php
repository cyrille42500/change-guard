<?php

declare(strict_types=1);

namespace ChangeGuard\Command;

use ChangeGuard\Console\ConsoleText;
use Symfony\Component\Console\Exception\ExceptionInterface;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\ConsoleOutputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Exits 2, not the console application's 1 that CI reads as breaking, when the input cannot be bound or validated
 * (a missing argument or an unknown option). The using command calls {@see self::inputAccepted()} first in execute(),
 * so a console exception raised from execute() is left to the application.
 *
 * @internal
 */
trait InputErrorExit
{
    private bool $executing = false;

    public function run(InputInterface $input, OutputInterface $output): int
    {
        try {
            return parent::run($input, $output);
        } catch (ExceptionInterface $exception) {
            if ($this->executing) {
                throw $exception;
            }

            $errors = $output instanceof ConsoleOutputInterface ? $output->getErrorOutput() : $output;
            $errors->writeln([
                '<error>Error:</error> '.ConsoleText::escape($exception->getMessage()),
                'Usage: '.ConsoleText::escape($this->getName().' '.$this->getNativeDefinition()->getSynopsis(true)),
            ], OutputInterface::VERBOSITY_QUIET);

            return 2;
        } finally {
            $this->executing = false;
        }
    }

    private function inputAccepted(): void
    {
        $this->executing = true;
    }
}
