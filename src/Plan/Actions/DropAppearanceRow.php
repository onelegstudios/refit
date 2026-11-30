<?php

declare(strict_types=1);

namespace Onelegstudios\Refit\Plan\Actions;

use Onelegstudios\Refit\Plan\Report;
use Onelegstudios\Refit\Project\Project;
use Onelegstudios\Refit\Tasks\DarkModeSwitch;

/**
 * Take the appearance row out of the settings menu.
 *
 * The other half of removing the page. Left behind, the link is not dead but
 * fatal: `route('appearance.edit')` throws once the route is gone, so every
 * settings page in the application stops rendering.
 *
 * The row is found by the route it names rather than by the words on it, which
 * is what makes this work on a translated menu and after a library migration.
 *
 * A whole line goes, because that is how every kit writes the row. A row spread
 * over several lines would leave this sweep holding a broken tag, which
 * {@see BladeSweep}'s guard catches: the file is left alone and reported.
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
