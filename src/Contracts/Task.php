<?php

declare(strict_types=1);

namespace Onelegstudios\Refit\Contracts;

use Onelegstudios\Refit\Plan\Plan;
use Onelegstudios\Refit\Plan\Report;
use Onelegstudios\Refit\Project\Project;
use Onelegstudios\Refit\Refit;
use Onelegstudios\Refit\Tasks\TaskGroup;

/**
 * An optional task the user can choose to run. A package can register its own
 * through the {@see Refit} registry.
 *
 * @see /docs/custom-tasks
 */
interface Task
{
    /**
     * Stable identifier, used by `--answers` and in tests.
     */
    public function key(): string;

    public function group(): TaskGroup;

    public function label(): string;

    /**
     * The one line shown under the list while this task is highlighted.
     *
     * Truncated to the width of the box, which the longest offered label
     * decides, so keep it under about 45 characters.
     */
    public function hint(): string;

    /**
     * Whether this task makes sense for the detected project.
     *
     * A task that cannot apply is never offered, so the user is not asked to
     * choose between tasks that would silently do nothing.
     */
    public function appliesTo(Project $project): bool;

    public function contribute(Plan $plan, Project $project, Report $report): void;
}
