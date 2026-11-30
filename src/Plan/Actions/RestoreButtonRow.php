<?php

declare(strict_types=1);

namespace Onelegstudios\Refit\Plan\Actions;

use Onelegstudios\Refit\Blade\Attribute;
use Onelegstudios\Refit\Blade\Edits;
use Onelegstudios\Refit\Blade\Element;
use Onelegstudios\Refit\Blade\Nesting;
use Onelegstudios\Refit\Blade\Tag;
use Onelegstudios\Refit\Libraries\SheafLibrary;
use Onelegstudios\Refit\Plan\Report;
use Onelegstudios\Refit\Project\Project;

/**
 * Give a button's contents back the row Flux laid them out in.
 *
 * Both libraries build a button as a flex row, and the difference is one box.
 * Flux's children are the flex items. Sheaf wraps the whole slot in a
 * `<span data-text>` first, and inside it the children are back in ordinary
 * block flow — which matters because Tailwind's preflight sets
 * `svg { display: block }`.
 *
 * The team switcher is where the kit shows it: an icon, the team name and a
 * chevron come out as three stacked lines, and the chevron's `ms-auto` has no
 * free space to push against.
 *
 * So the wrapper is taken out of the layout with `display: contents` and the
 * children are the button's flex items again. One utility on a tag the view
 * already writes, rather than a wrapper refit would have to invent.
 *
 * The second utility pays for the first. Sheaf dims a loading button's contents
 * with a selector naming that same span, and opacity on a box that has stopped
 * generating one does nothing — so it is restated one level down.
 *
 * Only buttons whose slot holds markup are touched.
 *
 * @see /docs/development/internals/component-mapping#a-button-is-a-row-minus-one-box
 */
final class RestoreButtonRow extends BladeSweep
{
    private const string TARGET = 'x-ui.button';

    /** Take the slot wrapper out of the layout, and dim what it now wraps. */
    private const array ROW = [
        '[&>[data-text]]:contents',
        '[&>[data-loading=true]:first-child~[data-text]>*]:opacity-0',
    ];

    /** Slot contents holding an element of any kind — a tag, not an echo. */
    private const string MARKUP = '/<[a-zA-Z]/';

    public function __construct(private readonly Nesting $nesting = new Nesting) {}

    public function describe(): string
    {
        return 'row    the button contents Sheaf stacks down the page';
    }

    protected function transform(string $source, string $path, Project $project, Report $report): string
    {
        // Sheaf's own button is where the wrapper is written, and the place to
        // read it rather than to work around it.
        if (str_starts_with($path, SheafLibrary::COMPONENT_DIRECTORY.'/')) {
            return $source;
        }

        $edits = new Edits;

        foreach ($this->nesting->elements($source, [self::TARGET]) as $element) {
            if ($element->name() !== self::TARGET || ! $this->holdsMarkup($source, $element)) {
                continue;
            }

            $this->row($edits, $element->open);
        }

        return $edits->apply($source);
    }

    /**
     * Is there anything in this button that block flow would stack?
     */
    private function holdsMarkup(string $source, Element $element): bool
    {
        $start = $element->contentStart();

        return preg_match(self::MARKUP, substr($source, $start, $element->closes - $start)) === 1;
    }

    /**
     * Add the row to one button, in whichever way its class attribute allows.
     *
     * A bound `:class` is a decision the application made in PHP, and appending
     * to it would mean editing an expression.
     */
    private function row(Edits $edits, Tag $tag): void
    {
        if ($tag->has(':class')) {
            return;
        }

        $class = $tag->attribute('class');
        $row = implode(' ', self::ROW);

        if (! $class instanceof Attribute) {
            $edits->replace(
                $tag->nameOffset() + strlen($tag->name),
                0,
                sprintf(' class="%s"', $row),
            );

            return;
        }

        // A bare `class` with no value at all is not markup refit wrote and not
        // markup it can append to.
        if ($class->isBoolean()) {
            return;
        }

        $classes = $class->value ?? '';

        if (str_contains($classes, self::ROW[0])) {
            return;
        }

        $edits->replace(
            $class->valueOffset() + $class->valueLength(),
            0,
            ($classes === '' ? '' : ' ').$row,
        );
    }
}
