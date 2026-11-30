<?php

declare(strict_types=1);

namespace Onelegstudios\Refit\Plan\Actions;

use Onelegstudios\Refit\Plan\Report;
use Onelegstudios\Refit\Project\Project;
use Onelegstudios\Refit\Tasks\LoginLinks;

/**
 * Put a block of developer login links under the login form.
 *
 * Swept over the tree rather than aimed at a path, because where the login view
 * lives is not settled until the move stage is over. The form's own
 * `route('login.store')` identifies it instead — the one line every variation's
 * login view has and no other view does.
 *
 * The block goes directly under the form and above whatever the kit writes below
 * it, so the "Don't have an account?" footer stays last on the page. It is a
 * card with one heading and a row of logins under it, divided by pipes, the
 * heading carrying the verb for all of them.
 *
 * The card is the library's own component, which is why the tag is passed in.
 * Both spellings have to be known up front, because this runs in the same
 * reconcile pass as the migration that renames Flux's tags and after it.
 *
 * Everything inside is wrapped in `@env('local')`, which is belt and braces: the
 * package throws outside its own `allowed_environments` and is installed as a
 * dev dependency.
 *
 * A view that already has a login link in it is left alone.
 *
 * @see LoginLinks
 * @see /docs/tasks#offer-developer-logins-on-the-login-page
 */
final class OfferDeveloperLogins extends BladeSweep
{
    /**
     * The route the kit's login form posts to, and so what makes a view the
     * login view.
     */
    public const string MARKER = "route('login.store')";

    /**
     * The component the links are written as, both to write and to recognise.
     */
    public const string COMPONENT = 'x-login-link';

    /**
     * What the heading over the links reads, which is also what makes the links
     * themselves short enough to sit in a row.
     */
    private const string HEADING = 'Log in as';

    /**
     * The card a run that has chosen nothing writes, which is the kit's own: the
     * starter kit ships Flux, and `flux:card` is in the free edition.
     *
     * `outline` is Flux's card with no fill of its own. The other variants paint
     * a tint mixed for the page they were drawn on, so a project that later gives
     * this page a background gets a card sitting on a patch of the old one.
     *
     * @var array{string, string}
     */
    public const array FLUX_CARD = ['flux:card', 'variant="outline"'];

    /**
     * The heading, in the component the page's own headings are written with.
     *
     * At the size that matches the labels over the inputs above it, which is the
     * line this one belongs with — not the page's title, which is `xl` and
     * belongs to the page rather than to a panel inside it.
     *
     * `base` is Flux's own default, written out rather than left unsaid, because
     * a value in the file is a value that can be translated.
     *
     * @var array{string, string}
     */
    public const array FLUX_HEADING = ['flux:heading', 'size="base"'];

    /**
     * What the card is asked for beyond its own surface: a shape, room inside,
     * small text and centred under the form it follows.
     *
     * The shape and the room are written out rather than left to the component,
     * because neither library keeps them on the tag — Flux derives both from CSS
     * variables, Sheaf from `:where()` defaults — so a project whose build is
     * missing that stylesheet gets a square, unpadded box. Utilities land in
     * Tailwind's own layer, above both.
     *
     * Centred, like the footer the kit writes under it: a row that wraps reads
     * better centred than ragged.
     */
    private const string CARD = 'rounded-lg p-4 text-sm text-center';

    /**
     * All the heading is asked for beyond being one: room under it. Its size,
     * weight and colour are the component's, which is the point of using it.
     */
    private const string LABEL = 'mb-2';

    /**
     * The row itself. Each login renders as a form of its own, so they are laid
     * out rather than flowed, and they wrap on a narrow screen instead of pushing
     * the panel wider than the form above it.
     *
     * `gap-x-3` rather than `gap-x-2`: a pipe is a thin mark between two words,
     * and at this text size eight pixels does not read as a divider.
     */
    private const string ROW = 'flex flex-wrap items-center justify-center gap-x-3 gap-y-1.5';

    /**
     * The pipes between them: faint, and hidden from a screen reader, which has
     * the forms themselves to go on and nothing to gain from the punctuation.
     */
    private const string SEPARATOR = 'text-zinc-300 dark:text-zinc-600';

    private bool $placed = false;

    /**
     * @param  list<string>  $links  one rendered `<x-login-link />` per account
     * @param  array{string, string}  $card  the panel's tag and props, as the library the run ends on spells them
     * @param  array{string, string}  $heading  its heading's, which are not the same two words in both libraries
     */
    public function __construct(
        private readonly array $links,
        private readonly array $card = self::FLUX_CARD,
        private readonly array $heading = self::FLUX_HEADING,
    ) {}

    public function describe(): string
    {
        return sprintf(
            'edit   the login view — %d developer login%s under the form, for local only',
            count($this->links),
            count($this->links) === 1 ? '' : 's',
        );
    }

    protected function transform(string $source, string $path, Project $project, Report $report): string
    {
        if ($this->links === [] || $this->placed) {
            return $source;
        }

        $marker = strpos($source, self::MARKER);

        if ($marker === false || str_contains($source, '<'.self::COMPONENT)) {
            return $source;
        }

        $closes = strpos($source, '</form>', $marker);

        if ($closes === false) {
            $report->warn(sprintf(
                'Left %s alone — it posts to the login route but has no form to put the developer logins under.',
                $path,
            ));

            return $source;
        }

        $line = strpos($source, "\n", $closes);
        $this->placed = true;

        $report->note(sprintf(
            'Added %d developer login(s) to %s. They render in the local environment only, and an account that does not exist yet is created the first time its link is used.',
            count($this->links),
            $path,
        ));

        return substr_replace(
            $source,
            "\n".$this->block($this->indent($source, $closes))."\n",
            $line === false ? strlen($source) : $line + 1,
            0,
        );
    }

    /**
     * A sweep that found no login view has nothing to say for itself here — the
     * task only plans this once it has seen one, so a tree without one means
     * something moved it out from under the plan.
     */
    protected function finish(Report $report): void
    {
        if (! $this->placed) {
            $report->warn(
                'Could not find the login view, so no developer logins were added. '
                .'Write `<x-login-link />` into it yourself — the package is installed.',
            );
        }
    }

    /**
     * The block, indented to sit where the form it follows does.
     */
    private function block(string $indent): string
    {
        $lines = [
            $indent."@env('local')",
            $indent.'    '.$this->open($this->card, self::CARD),
            $indent.'        '.$this->open($this->heading, self::LABEL).self::HEADING.$this->close($this->heading),
            $indent.'        <div class="'.self::ROW.'">',
        ];

        foreach ($this->links as $index => $link) {
            if ($index > 0) {
                $lines[] = $indent.'            <span aria-hidden="true" class="'.self::SEPARATOR.'">|</span>';
            }

            $lines[] = $indent.'            '.$link;
        }

        $lines[] = $indent.'        </div>';
        $lines[] = $indent.'    '.$this->close($this->card);
        $lines[] = $indent.'@endenv';

        return implode("\n", $lines);
    }

    /**
     * One component's opening tag: its own props, then the classes this block
     * asks of it.
     *
     * The props are written before the class rather than after so the tag reads
     * the way the kit's own do — what the component is, then what this use of it
     * looks like. A component with nothing to pass closes straight on its class.
     *
     * @param  array{string, string}  $component
     */
    private function open(array $component, string $classes): string
    {
        return rtrim('<'.$component[0].' '.$component[1]).' class="'.$classes.'">';
    }

    /**
     * @param  array{string, string}  $component
     */
    private function close(array $component): string
    {
        return '</'.$component[0].'>';
    }
}
