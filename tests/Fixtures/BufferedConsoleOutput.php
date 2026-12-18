<?php

declare(strict_types=1);

namespace ChangeGuard\Tests\Fixtures;

use Symfony\Component\Console\Application;
use Symfony\Component\Console\Formatter\OutputFormatterInterface;
use Symfony\Component\Console\Input\ArgvInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Console\Output\ConsoleOutputInterface;
use Symfony\Component\Console\Output\ConsoleSectionOutput;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * A console output with stdout and stderr kept apart in memory, like ConsoleOutput; stdout can be made to fail.
 */
final class BufferedConsoleOutput extends BufferedOutput implements ConsoleOutputInterface
{
    private OutputInterface $errors;

    public function __construct(private readonly bool $failingStdout = false)
    {
        parent::__construct();
        $this->errors = new BufferedOutput();
    }

    public function getErrorOutput(): OutputInterface
    {
        return $this->errors;
    }

    public function setErrorOutput(OutputInterface $error): void
    {
        $this->errors = $error;
    }

    /**
     * Runs a command line as bin/console would, into this output. SHELL_VERBOSITY is cleared first, as
     * ApplicationTester does, so that only the given options set the verbosity, then restored.
     *
     * @param list<string> $arguments the command name, then its arguments and options
     */
    public function runCommandLine(Application $application, array $arguments): int
    {
        $previous = [getenv('SHELL_VERBOSITY'), $_ENV['SHELL_VERBOSITY'] ?? null, $_SERVER['SHELL_VERBOSITY'] ?? null];
        putenv('SHELL_VERBOSITY');
        self::setShellVerbosity($_ENV, null);
        self::setShellVerbosity($_SERVER, null);
        try {
            return $application->run(new ArgvInput(['bin/console', ...$arguments]), $this);
        } finally {
            putenv(false === $previous[0] ? 'SHELL_VERBOSITY' : 'SHELL_VERBOSITY='.$previous[0]);
            self::setShellVerbosity($_ENV, $previous[1]);
            self::setShellVerbosity($_SERVER, $previous[2]);
        }
    }

    public function fetchErrors(): string
    {
        \assert($this->errors instanceof BufferedOutput);

        return $this->errors->fetch();
    }

    public function section(): ConsoleSectionOutput
    {
        throw new \LogicException('Sections are not supported.');
    }

    public function setVerbosity(int $level): void
    {
        parent::setVerbosity($level);
        $this->errors->setVerbosity($level);
    }

    public function setDecorated(bool $decorated): void
    {
        parent::setDecorated($decorated);
        $this->errors->setDecorated($decorated);
    }

    public function setFormatter(OutputFormatterInterface $formatter): void
    {
        parent::setFormatter($formatter);
        $this->errors->setFormatter($formatter);
    }

    protected function doWrite(string $message, bool $newline): void
    {
        if ($this->failingStdout) {
            throw new \RuntimeException('Broken pipe <error>x</error>');
        }
        parent::doWrite($message, $newline);
    }

    /**
     * @param array<mixed> $variables
     */
    private static function setShellVerbosity(array &$variables, mixed $value): void
    {
        if (null === $value) {
            unset($variables['SHELL_VERBOSITY']);
        } else {
            $variables['SHELL_VERBOSITY'] = $value;
        }
    }
}
