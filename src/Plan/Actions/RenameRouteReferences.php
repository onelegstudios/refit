<?php

declare(strict_types=1);

namespace Onelegstudios\Refit\Plan\Actions;

use Onelegstudios\Refit\Contracts\Action;
use Onelegstudios\Refit\Plan\Report;
use Onelegstudios\Refit\Project\Project;
use Symfony\Component\Finder\Finder;

/**
 * Point `route()` calls at another route, in the PHP a removed one leaves behind.
 *
 * Deleting a route is the easy half. The hard half is everything that still
 * names it, because `route()` on a name Laravel cannot find throws rather than
 * returning an empty string — so a file that mentions it is not stale, it is
 * broken, and a test suite that was green before the run is red after it.
 *
 * Only the name inside `route()` is touched, in either quote style, and only in
 * the directories it is given. That keeps the rewrite to a substitution with one
 * meaning: this call wanted a route, and the route it wanted is now called
 * something else.
 *
 * Which directories is the caller's decision rather than this action's, because
 * the two halves of a project are not the same question. A test naming a route
 * is naming an example of something — a page behind a middleware — and swapping
 * the example keeps the test doing what it was written to do. Application code
 * naming a route is naming a destination, and a destination is a decision
 * nobody should be making on the reader's behalf.
 */
final class RenameRouteReferences implements Action
{
    /**
     * @param  string  $from  the route name that is going away
     * @param  string  $to  the route name to point at instead
     * @param  list<string>  $directories  project-relative, searched for PHP that names it
     */
    public function __construct(
        private readonly string $from,
        private readonly string $to,
        private readonly array $directories = ['tests'],
    ) {}

    public function describe(): string
    {
        return sprintf(
            'edit   %s — point route(\'%s\') at route(\'%s\')',
            implode(' and ', $this->directories),
            $this->from,
            $this->to,
        );
    }

    public function apply(Project $project, Report $report): void
    {
        $directories = array_values(array_filter(
            $this->directories,
            static fn (string $directory): bool => is_dir($project->path($directory)),
        ));

        if ($directories === []) {
            return;
        }

        $finder = Finder::create()
            ->files()
            ->in(array_map($project->path(...), $directories))
            ->name('*.php')
            ->sortByName();

        foreach ($finder as $file) {
            $source = (string) file_get_contents($file->getPathname());
            $rewritten = $this->rewrite($source);

            if ($rewritten === $source) {
                continue;
            }

            file_put_contents($file->getPathname(), $rewritten);

            $report->changed(str_replace(
                [$project->path().DIRECTORY_SEPARATOR, DIRECTORY_SEPARATOR],
                ['', '/'],
                $file->getPathname(),
            ));
        }
    }

    /**
     * The same source with every `route('from')` naming the new route instead.
     *
     * Both quote styles, because a project writes whichever it writes, and
     * nothing outside the call itself: a string that happens to read like the
     * route name somewhere else is not this action's to touch.
     */
    private function rewrite(string $source): string
    {
        return (string) preg_replace(
            sprintf('/\broute\(\s*([\'"])%s\1/', preg_quote($this->from, '/')),
            sprintf('route(${1}%s${1}', $this->to),
            $source,
        );
    }
}
