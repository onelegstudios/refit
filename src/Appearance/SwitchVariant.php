<?php

declare(strict_types=1);

namespace Onelegstudios\Refit\Appearance;

use Onelegstudios\Refit\Plan\Actions\RenderDarkModeSwitch;

/**
 * The shape a dark mode switch is drawn in.
 *
 * One component, several answers to the same question, because the question is
 * about the shell rather than about the feature. All of them are installed and
 * each shell wears the one that suits it, so the rest are a `variant` away
 * rather than another run away.
 *
 * {@see SwitchComponent} composes them into the one file, and
 * {@see RenderDarkModeSwitch} is where each shell's shape is written down.
 *
 * Two of them stop at light and dark, which is the real fork here. A control
 * with two states is the honest drawing of a pair — a switch cannot sit half way
 * across its track to mean "whatever the laptop says" — so {@see Toggle} and
 * {@see Button} leave `system` to the three that carry it.
 *
 * That difference is also what each one can draw without JavaScript.
 * Light-or-dark is what `.dark` on the `<html>` element already says, so a
 * `dark:` variant reads it on the first paint. The stored preference is not:
 * only the runtime can tell `system` from the dark it resolves to, so the
 * variants offering it bind their state instead.
 *
 * @see /docs/tasks#all-five-shapes-are-installed
 */
enum SwitchVariant: string
{
    /** A sun, a track with a knob, a moon. */
    case Toggle = 'toggle';

    /** One icon button, light to dark and back. */
    case Button = 'button';

    /** Light, dark and system, side by side. */
    case Segmented = 'segmented';

    /** One icon button, stepping through all three. */
    case Cycle = 'cycle';

    /** One icon button, opening a menu of all three. */
    case Dropdown = 'dropdown';

    /**
     * What this variant is, in a few words, for the line the plan previews.
     *
     * The label is a sentence offering a choice; this is the noun that choice
     * leaves behind, so a preview reads "the dark mode switch, as a segmented
     * control" rather than repeating the whole offer back.
     */
    public function shape(): string
    {
        return match ($this) {
            self::Toggle => 'a switch',
            self::Button => 'an icon button',
            self::Segmented => 'a segmented control',
            self::Cycle => 'a cycling icon button',
            self::Dropdown => 'a menu behind one icon',
        };
    }

    /**
     * The stub this variant is written from.
     *
     * A library whose composition of the shape differs by more than the names of
     * its components can have a copy of its own beside it, which is what
     * {@see SwitchComponent} looks for first.
     */
    public function stub(?string $library = null): string
    {
        return $library === null
            ? $this->value.'.blade.php.stub'
            : $this->value.'.'.$library.'.blade.php.stub';
    }
}
