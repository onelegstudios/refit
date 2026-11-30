<?php

declare(strict_types=1);

namespace Onelegstudios\Refit\Contracts;

use Onelegstudios\Refit\Icons\IconStrategy;
use Onelegstudios\Refit\Libraries\Vocabulary;
use Onelegstudios\Refit\Plan\Plan;
use Onelegstudios\Refit\Plan\Report;
use Onelegstudios\Refit\Project\LibraryInstall;
use Onelegstudios\Refit\Project\Project;
use Onelegstudios\Refit\Refit;

/**
 * A UI component library refit can leave a project on.
 *
 * The starter kit ships Flux, so the source is always Flux and a `Library` is
 * always the target. Each target owns its own translation from Flux, which keeps
 * a third library to one class rather than a matrix of pairs.
 *
 * Registered like tasks, through the {@see Refit} registry.
 *
 * @see /docs/development/internals/component-mapping
 */
interface Library
{
    /**
     * Stable identifier, used by `--answers` and in tests.
     */
    public function key(): string;

    public function label(): string;

    /**
     * The one line shown under the list while this library is highlighted.
     * Truncated to the width of the box, so keep it under about 59 characters.
     */
    public function hint(): string;

    /**
     * How this library spells its tags and icons.
     */
    public function vocabulary(): Vocabulary;

    /**
     * This library's footprint in a project, or null when it is not installed.
     */
    public function detect(string $root): ?LibraryInstall;

    /**
     * Reasons this project cannot be moved onto this library, as sentences the
     * user can act on. An empty list means go.
     *
     * Checked after the target is chosen rather than before, so the user is told
     * what to run rather than having the option quietly withheld.
     *
     * @return list<string>
     */
    public function preflight(Project $project): array;

    /**
     * The icon answers this target can offer. How an icon resolves is a property
     * of the library, so the question is the library's to ask.
     *
     * @return list<IconStrategy>
     */
    public function iconStrategies(): array;

    public function planIcons(Plan $plan, Project $project, IconStrategy $strategy, Report $report): void;

    /**
     * Everything needed to move a Flux starter kit onto this library.
     *
     * Contributed before the icon work, so the icon sweeps run against the tags
     * the migration produced. It takes the icon answer because installing a
     * library and choosing its icon set can be one decision: Sheaf picks up
     * Phosphor through a flag on the one-time `sheaf:init`.
     */
    public function planMigration(Plan $plan, Project $project, IconStrategy $strategy, Report $report): void;

    /**
     * Everything needed to take this library back out of a project that is
     * leaving it: the stylesheet lines it asked for, the Blade directives it
     * registers, the view directory it resolves through.
     *
     * The mirror of {@see planMigration()}. That one is asked of the target,
     * this one of every library the project has installed and is not ending on,
     * and after the migration, because what it removes is only dead once the
     * tags have moved.
     *
     * A library distributed by copying source into the application has nothing
     * to do here: refit does not delete what it did not write.
     */
    public function planTeardown(Plan $plan, Project $project, Report $report): void;
}
