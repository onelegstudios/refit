<?php

declare(strict_types=1);

namespace Onelegstudios\Refit\Plan\Actions;

use Onelegstudios\Refit\Plan\Report;
use Onelegstudios\Refit\Project\Project;
use Onelegstudios\Refit\Tasks\DarkModeSwitch;

/**
 * Take the appearance row out of the settings menu.
 *
 * The other half of removing the page: the view and its route go in earlier
 * stages, and this is the link that pointed at them. Left behind it is not a
 * dead link but a fatal one — `route('appearance.edit')` throws once the route
 * is gone, so every settings page in the application stops rendering.
 *
 * The row is found by the route it names rather than by the words on it, which
 * is what makes this work on a translated menu and after a library migration:
 * the tag is `<flux:navlist.item>` on one project and `<x-ui.navlist.item>` on
 * the next, and `route('appearance.edit')` is the same on both.
 *
 * A whole line goes, because that is how every kit writes the row — one item,
 * one line. A row spread over several lines would leave this sweep holding a
 * broken tag, and {@see BladeSweep}'s guard is what catches that: the file is
 * left alone and named in the report, which is the right outcome for a view
 * nobody here can read confidently.
 *
 * @see DarkModeSwitch
 */
final class DropAppearanceRow extends BladeSweep
{
    private int $dropped = 0;

    /**
     * @param  string  $route  the route name the row points at
     */
    public function __construct(private readonly string $route = DarkModeSwitch::ROUTE) {}

    public function describe(): string
    {
        return 'edit   the settings menu — drop the row the appearance page had';
    }

    protected function transform(string $source, string $path, Project $project, Report $report): string
    {
        $needle = sprintf("route('%s')", $this->route);

        if (! str_contains($source, $needle)) {
            return $source;
        }

        $lines = preg_split('/\R/', $source);

        if ($lines === false) {
            return $source;
        }

        $kept = array_values(array_filter(
            $lines,
            static fn (string $line): bool => ! str_contains($line, $needle),
        ));

        $this->dropped += count($lines) - count($kept);

        return implode("\n", $kept);
    }

    protected function finish(Report $report): void
    {
        if ($this->dropped === 0) {
            $report->warn(sprintf(
                'Found no settings row pointing at "%s". If something still links to the appearance '
                .'page, it will fail once the route is gone.',
                $this->route,
            ));
        }

        $this->dropped = 0;
    }
}
