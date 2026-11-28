<?php

declare(strict_types=1);

namespace Onelegstudios\Refit\Plan\Actions;

use Onelegstudios\Refit\Blade\TagRewriter;
use Onelegstudios\Refit\Contracts\Action;
use Onelegstudios\Refit\Layouts\LayoutFamily;
use Onelegstudios\Refit\Plan\Report;
use Onelegstudios\Refit\Project\Project;

/**
 * Point a delegating layout at a different variant.
 *
 * The whole of the kit's layout choice is the tag in one file:
 *
 *     <x-layouts::app.sidebar :title="$title ?? null">
 *         <flux:main>{{ $slot }}</flux:main>
 *     </x-layouts::app.sidebar>
 *
 * so switching shells is a rename of that tag and its closing form, and nothing
 * else: every view names `layouts/app`, the variants all take the same slot, and
 * the attributes the wrapper passes through are the same either way.
 *
 * It runs in the write stage rather than reconcile, early enough that the rest of
 * the plan reads the answer off disk — the fold in {@see FlattenLayoutFamily}
 * looks the rendered variant up when it runs, so it folds the one that was
 * chosen here without being told about it.
 */
final class RenderLayoutVariant implements Action
{
    public function __construct(
        private readonly LayoutFamily $family,
        private readonly string $from,
        private readonly string $to,
        private readonly TagRewriter $rewriter = new TagRewriter,
    ) {}

    public function describe(): string
    {
        return sprintf(
            'edit   %s — render <%s> instead of <%s>',
            $this->family->delegate(),
            $this->family->component($this->to),
            $this->family->component($this->from),
        );
    }

    public function apply(Project $project, Report $report): void
    {
        $delegate = $this->family->delegate();

        if (! $project->exists($delegate)) {
            $report->warn("Skipped switching [{$delegate}] — it does not exist.");

            return;
        }

        $source = $project->get($delegate);

        $rewritten = $this->rewriter->rename(
            $source,
            $this->family->component($this->from),
            $this->family->component($this->to),
        );

        if ($rewritten === $source) {
            $report->warn(sprintf(
                'Left %s alone — it no longer renders <%s>.',
                $delegate,
                $this->family->component($this->from),
            ));

            return;
        }

        file_put_contents($project->path($delegate), $rewritten);

        $report->changed($delegate);
        $report->note(sprintf('%s now renders the %s layout', $delegate, $this->to));
    }
}
