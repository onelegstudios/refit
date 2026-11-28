<?php

declare(strict_types=1);

namespace Onelegstudios\Refit\Appearance;

use Onelegstudios\Refit\Plan\Actions\RenderDarkModeSwitch;
use Onelegstudios\Refit\Tasks\DarkModeSwitch;

/**
 * The shape a dark mode switch is drawn in.
 *
 * One component, four common answers to the same question, because the question
 * is about the shell rather than about the feature: a switch belongs beside a
 * user menu in a sidebar, an icon button belongs in a crowded header, and a
 * segmented control belongs where there is room to show all three appearances at
 * once. The project cannot answer that, so {@see DarkModeSwitch} asks it.
 *
 * All four are installed, and nothing is asked: each shell wears the shape that
 * suits it — the segmented control across a sidebar, the cycling button in a
 * header — and the rest are a `variant` away rather than another run away.
 * {@see SwitchComponent} is what composes them into the one file, and
 * {@see RenderDarkModeSwitch} is where each
 * shell's shape is written down.
 *
 * Two of them stop at light and dark, which is the real fork here rather than a
 * difference of dressing. Light and dark are a pair, and a control with two
 * states is the honest drawing of a pair — a switch cannot sit half way across
 * its track to mean "whatever the laptop says". So {@see Toggle} and
 * {@see Button} write the preference the reader picked and leave `system` to
 * whatever else offers it, while {@see Segmented}, {@see Cycle} and
 * {@see Dropdown} carry all three.
 *
 * That difference is also what each one can draw without JavaScript, and it is
 * worth knowing before changing one. Light-or-dark is the theme the document is
 * painting, which `.dark` on the `<html>` element already says and a `dark:`
 * variant can read — so those two are drawn correctly on the very first paint.
 * The stored preference is not: `system` and the dark it currently resolves to
 * are the same document and two different answers, and only the runtime can tell
 * them apart. The two variants that offer it bind their state instead.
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
