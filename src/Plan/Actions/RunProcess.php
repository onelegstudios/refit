<?php

declare(strict_types=1);

namespace Onelegstudios\Refit\Plan\Actions;

use Onelegstudios\Refit\Contracts\Action;
use Onelegstudios\Refit\Plan\DependencyFailed;
use Onelegstudios\Refit\Plan\Report;
use Onelegstudios\Refit\Project\Project;
use Symfony\Component\Process\Process;

/**
 * Run a command in the project root.
 *
 * A failure is reported rather than thrown by default: Pint and asset builds are
 * finishing touches, and a missing binary should not strand a project that has
 * already been rewritten successfully.
 *
 * `required: true` inverts that, for a command the rest of the plan is built on.
 * Installing the components every later rewrite points at is the case this exists
 * for — carrying on after that failed would rewrite an application onto
 * components that are not there.
 */
final class RunProcess implements Action
{
    /**
     * @param  list<string>  $command
     * @param  bool  $required  Abort the run when this fails, rather than noting it.
     * @param  list<string>  $secrets  Argument values to redact wherever this command is written down.
     */
    public function __construct(
        private readonly array $command,
        private readonly string $description,
        private readonly int $timeout = 300,
        private readonly bool $required = false,
        private readonly array $secrets = [],
    ) {}

    /**
     * What the command is for, in words — `Installing Sheaf's CLI`.
     */
    public function description(): string
    {
        return $this->description;
    }

    public function describe(): string
    {
        return sprintf('run    %s (%s)', $this->printable(), $this->description);
    }

    public function apply(Project $project, Report $report): void
    {
        $process = new Process($this->command, $project->root, timeout: $this->timeout);

        $process->run();

        if ($process->isSuccessful()) {
            $report->note($this->description.' succeeded.');

            return;
        }

        $reason = trim($process->getErrorOutput());
        $reason = $reason !== '' ? $reason : trim($process->getOutput());
        $reason = $reason !== '' ? $reason : 'no output';

        if ($this->required) {
            throw new DependencyFailed(sprintf(
                "%s failed, so refit stopped before changing anything.\n\n%s\n\nRun `%s` yourself, then run refit again.",
                $this->description,
                $reason,
                $this->printable(),
            ));
        }

        $report->warn(sprintf(
            '%s failed (%s). Run `%s` yourself to see why.',
            $this->description,
            $reason,
            $this->printable(),
        ));
    }

    /**
     * The command in words, with any secret among its arguments redacted.
     *
     * Refit prints the plan, echoes every action as it runs and writes its
     * warnings to a file, so a licence key passed as an argument would end up in
     * all three. The process gets the real value; nothing that is read does.
     */
    private function printable(): string
    {
        return str_replace($this->secrets, '********', implode(' ', $this->command));
    }
}
