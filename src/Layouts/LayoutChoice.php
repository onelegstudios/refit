<?php

declare(strict_types=1);

namespace Onelegstudios\Refit\Layouts;

use Onelegstudios\Refit\Libraries\SheafLibrary;
use Onelegstudios\Refit\Plan\Actions\RenderLayoutVariant;
use Onelegstudios\Refit\Plan\Actions\ReplaceInFile;
use Onelegstudios\Refit\Plan\Plan;
use Onelegstudios\Refit\Plan\Report;
use Onelegstudios\Refit\Plan\Stage;
use Onelegstudios\Refit\Project\Project;
use Onelegstudios\Refit\Questions\Answers;
use Onelegstudios\Refit\Questions\Question;
use Onelegstudios\Refit\Tasks\KeepOneLayout;

/**
 * Which layout each family should render, as the user answered it.
 *
 * The kit ships two app shells and three auth layouts, renders one of each, and
 * leaves the rest on disk — so the application you were given is one line in
 * `layouts/app.blade.php` away from a different-looking application. The project
 * cannot answer which one you want: every variant is equally installed, and the
 * one being rendered is the kit's choice rather than yours.
 *
 * Asked up front beside the library and the icon set rather than offered as a
 * task, for the reason the Flux Pro question is: it decides what the project *is*
 * before anything is planned, and the plan after it reads the answer.
 * {@see KeepOneLayout} keeps the variant that is going to be rendered rather than
 * the one that was, so picking a new shell and the cleanup together deletes the
 * layouts you did not choose — not the one you just did.
 *
 * Choosing is all this does. The variants you did not pick stay on disk, where
 * the cleanup task will delete them and the flattening task will move them up
 * beside the layouts, exactly as they did before there was a question.
 */
final class LayoutChoice
{
    /**
     * The wrapper the app layouts put the slot in, and the attribute that caps
     * its width.
     */
    private const string MAIN = '<flux:main>';

    private const string CONTAINED_MAIN = '<flux:main container>';

    /**
     * The variant, per family, whose own top bar is a container — so the main
     * wrapping the slot has to be one as well.
     *
     * @var array<string, string>
     */
    private const array CONTAINED = ['app' => 'header'];

    /**
     * The line each variant is offered as, per family.
     *
     * A variant missing from here is still offered, under its own name — a kit
     * variation can ship a layout refit has never heard of, and a question that
     * hid it would be worse than one that describes it plainly.
     *
     * @var array<string, array<string, string>>
     */
    private const array DESCRIPTIONS = [
        'app' => [
            'sidebar' => 'Sidebar — navigation down the left, collapsing to a drawer on mobile',
            'header' => 'Header — navigation across the top, in a bar the width of the content',
        ],
        'auth' => [
            'simple' => 'Simple — the form centred on the page, with the logo above it',
            'card' => 'Card — the form centred in a bordered card',
            'split' => 'Split — the form beside a dark panel with an inspiring quote',
        ],
    ];

    /**
     * The question put for each family, keyed by family name.
     *
     * @var array<string, string>
     */
    private const array LABELS = [
        'app' => 'Which layout should the signed-in pages use?',
        'auth' => 'Which layout should the login and registration pages use?',
    ];

    public function __construct(private readonly Answers $answers = new Answers) {}

    /**
     * The questions to put, one per family with a choice left in it.
     *
     * A family with a single variant is not asked about: there is nothing to
     * choose between. Nor is one whose delegating layout refit cannot read, since
     * it has no idea what the answer would be changing from.
     *
     * @param  list<string>  $families
     * @return list<Question>
     */
    public static function questions(Project $project, array $families = LayoutFamily::FAMILIES): array
    {
        $questions = [];

        foreach (LayoutFamily::all($families) as $family) {
            $variants = $family->variants($project);
            $rendered = $family->rendered($project);

            if (count($variants) < 2 || $rendered === null) {
                continue;
            }

            $questions[] = new Question(
                key: $family->name,
                label: self::LABELS[$family->name] ?? sprintf('Which %s layout should the application use?', $family->name),
                options: self::options($family, $variants),
                default: $rendered,
                hint: sprintf(
                    'The kit renders %s. The others stay where they are — the cleanup task is what deletes them.',
                    $rendered,
                ),
            );
        }

        return $questions;
    }

    /**
     * The variant a family is to render, where that was asked at all.
     */
    public function variant(string $family): ?string
    {
        $chosen = $this->answers->get($family);

        return $chosen === '' ? null : $chosen;
    }

    public function contribute(Plan $plan, Project $project, Report $report): void
    {
        foreach (array_keys($this->answers->all()) as $name) {
            $this->render($plan, $project, $report, new LayoutFamily((string) $name));
        }
    }

    /**
     * Point one family's delegating layout at the variant that was chosen.
     */
    private function render(Plan $plan, Project $project, Report $report, LayoutFamily $family): void
    {
        $chosen = $this->variant($family->name);
        $rendered = $family->rendered($project);

        if ($chosen === null || $rendered === null || $chosen === $rendered) {
            return;
        }

        if (! $project->exists($family->variant($chosen))) {
            $report->warn(sprintf(
                'Left %s alone — there is no %s to render.',
                $family->delegate(),
                $family->variant($chosen),
            ));

            return;
        }

        $plan->add(Stage::Write, new RenderLayoutVariant($family, $rendered, $chosen));

        $this->contain($plan, $project, $family, $chosen);
    }

    /**
     * Keep the main the delegating layout wraps the slot in level with the shell.
     *
     * The header layout's top bar is a `container`, which centres it and caps it
     * at Flux's content width; the sidebar layout's is not, because a sidebar
     * already does the capping. The main around the slot has to agree with
     * whichever one is above it, or the page runs out to the window edges under a
     * bar that stops well short of them.
     *
     * Only for a family that wraps the slot at all, and only on a project
     * staying on Flux. Sheaf's main is a grid area of its own layout component
     * rather than a wrapper around the slot, so the Sheaf migration takes this
     * element out of the delegating layout altogether and the stub it writes
     * handles its own width.
     */
    private function contain(Plan $plan, Project $project, LayoutFamily $family, string $chosen): void
    {
        $contained = self::CONTAINED[$family->name] ?? null;

        if ($contained === null || $project->targets(SheafLibrary::KEY)) {
            return;
        }

        [$from, $to] = $chosen === $contained
            ? [self::MAIN, self::CONTAINED_MAIN]
            : [self::CONTAINED_MAIN, self::MAIN];

        if (! str_contains($project->get($family->delegate()), $from)) {
            return;
        }

        $plan->add(Stage::Write, new ReplaceInFile(
            $family->delegate(),
            $from,
            $to,
            $chosen === $contained
                ? sprintf('edit   %s — cap <flux:main> at the content width, to line up with the %s bar', $family->delegate(), $chosen)
                : sprintf('edit   %s — uncap <flux:main>, which the %s layout does not need', $family->delegate(), $chosen),
        ));
    }

    /**
     * @param  list<string>  $variants
     * @return array<string, string>
     */
    private static function options(LayoutFamily $family, array $variants): array
    {
        $options = [];

        foreach ($variants as $variant) {
            $options[$variant] = self::DESCRIPTIONS[$family->name][$variant] ?? $variant;
        }

        return $options;
    }
}
