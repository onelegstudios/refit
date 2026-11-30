<?php

declare(strict_types=1);

namespace Onelegstudios\Refit\Libraries\Flux;

use Onelegstudios\Refit\Plan\Actions\DeleteFile;
use Onelegstudios\Refit\Plan\Actions\RemoveBladeDirectives;
use Onelegstudios\Refit\Plan\Actions\RemoveDirectoryIfEmpty;
use Onelegstudios\Refit\Plan\Actions\RemoveLinesContaining;
use Onelegstudios\Refit\Plan\Plan;
use Onelegstudios\Refit\Plan\Report;
use Onelegstudios\Refit\Plan\Stage;
use Onelegstudios\Refit\Project\Project;

/**
 * Take Flux's remaining traces out of a project that has moved off it.
 *
 * The component tags are gone by the time this runs, but three things outlive
 * them: the two Tailwind `@source` lines pointing into Flux's vendor stubs, the
 * `@fluxAppearance` and `@fluxScripts` directives, and `resources/views/flux`, a
 * directory that exists only to intercept Flux's own resolution.
 *
 * None of it is specific to where the project is going, which is the argument
 * for it living here rather than in the target: Sheaf does not need to know what
 * a `@fluxAppearance` is.
 *
 * The directives are the one part that cannot be planned file by file. This runs
 * after the target has contributed but before it has written anything, and a
 * target may rewrite the very files the directives are in.
 *
 * The Composer package itself is not removed. Refit prints the line rather than
 * running it, the same way it does for its own uninstall.
 *
 * @see /docs/libraries#leaving-a-library
 */
final class Teardown
{
    private const string STYLESHEET = 'resources/css/app.css';

    /**
     * Blade directives Flux registers, which fatal once the package is gone.
     *
     * @var list<string>
     */
    private const array DIRECTIVES = ['@fluxAppearance', '@fluxScripts'];

    /**
     * The stylesheet's Flux lines, both the import and the two `@source` globs.
     *
     * One file that no target rewrites, so this one can still be planned by name.
     */
    private const string STYLESHEET_NEEDLE = 'livewire/flux';

    public function contribute(Plan $plan, Project $project, Report $report): void
    {
        if ($project->exists(self::STYLESHEET) && str_contains($project->get(self::STYLESHEET), self::STYLESHEET_NEEDLE)) {
            $plan->add(Stage::Write, new RemoveLinesContaining(
                self::STYLESHEET,
                self::STYLESHEET_NEEDLE,
                'edit   '.self::STYLESHEET.' — drop the Flux @source lines',
            ));
        }

        // Swept rather than planned file by file: the target rewrites the chrome
        // from its own stubs in this same stage, so the list of files carrying a
        // directive is only true until it runs. See RemoveBladeDirectives.
        if ($this->directivesUsed($project)) {
            $plan->add(Stage::Write, new RemoveBladeDirectives(self::DIRECTIVES));
        }

        // The overrides only ever existed to intercept Flux's own resolution, so
        // they mean nothing once Flux is gone. Emptied at Move, alongside the
        // other structural work, then the directories go with them.
        $overrides = Overrides::files($project);

        foreach ($overrides as $path) {
            $plan->add(Stage::Move, new DeleteFile(
                $path,
                sprintf('delete %s (a Flux override, with nothing left to override)', $path),
            ));
        }

        foreach ([...Overrides::directories($overrides), Overrides::ROOT] as $directory) {
            $plan->add(Stage::Move, new RemoveDirectoryIfEmpty($directory));
        }

        $report->note('Flux is no longer referenced. Run `composer remove livewire/flux` to drop the package itself.');
    }

    /**
     * Whether any view still names one of the directives.
     *
     * A read, not a promise: it decides whether the sweep is worth a line in the
     * plan at all, and the sweep itself works out which files by the time it runs.
     */
    private function directivesUsed(Project $project): bool
    {
        foreach ($project->blades() as $path) {
            $source = $project->get($path);

            foreach (self::DIRECTIVES as $directive) {
                if (str_contains($source, $directive)) {
                    return true;
                }
            }
        }

        return false;
    }
}
