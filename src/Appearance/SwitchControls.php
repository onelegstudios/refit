<?php

declare(strict_types=1);

namespace Onelegstudios\Refit\Appearance;

use Onelegstudios\Refit\Libraries\FluxLibrary;
use Onelegstudios\Refit\Libraries\Sheaf\ComponentMap;
use Onelegstudios\Refit\Libraries\Sheaf\Components;
use Onelegstudios\Refit\Libraries\SheafLibrary;
use Onelegstudios\Refit\Libraries\Vocabulary;
use Onelegstudios\Refit\Plan\Actions\MuteSecondaryText;
use Onelegstudios\Refit\Plan\Actions\ShapeSegmentedGroups;

/**
 * The components one library gives a dark mode switch its parts from.
 *
 * A switch is a switch, a button is a button and three segments are a radio
 * group, and both libraries refit knows ship all three. So the shapes are
 * written out of the library the project is ending on rather than hand-rolled
 * out of utilities: the control picks up the accent colour, the focus ring, the
 * hover and the sizing the rest of the application already has, and a project
 * that restyles its buttons restyles this one with them.
 *
 * Only the pieces no library has are written by hand — the row a switch sits in
 * between its two icons, and the spans that swap one icon for another.
 *
 * Which tag each piece is spelled with is read out of {@see ComponentMap}, the
 * same table the migration renames the kit's own components through, so there is
 * one place where "Flux's radio is Sheaf's radio.item" is written down. Flux is
 * what the names start as, because Flux is what the kit ships.
 */
final class SwitchControls
{
    /**
     * Flux's names for the components a shape is built from.
     */
    private const string SWITCH = 'flux:switch';

    private const string BUTTON = 'flux:button';

    private const string RADIO_GROUP = 'flux:radio.group';

    private const string RADIO = 'flux:radio';

    private const string DROPDOWN = 'flux:dropdown';

    private const string MENU = 'flux:menu';

    private const string MENU_GROUP = 'flux:menu.radio.group';

    private const string MENU_RADIO = 'flux:menu.radio';

    private const string MENU_ITEM = 'flux:menu.item';

    /**
     * What Flux calls a segmented group, and the size that fits a row of chrome.
     *
     * `sm` trims the segment padding from `px-4` to `px-3`, which is what keeps
     * three icon-only segments from being wider than the user menu under them.
     */
    private const string SEGMENTED = 'variant="segmented" size="sm"';

    /**
     * Flux's prop for a button with no text in it.
     *
     * A Flux button squares itself when its slot is empty, which these are not:
     * the icon is in the slot rather than in the `icon` prop, because which icon
     * a shape shows is decided by `.dark` on the document and a prop cannot be
     * two names at once. So the shape says it out loud.
     *
     * Sheaf has no such prop. Nothing is written in its place — a prop a library
     * does not read is a stray HTML attribute, which is the bug
     * {@see MuteSecondaryText} exists to undo.
     */
    private const string SQUARE = ' square';

    /**
     * The components {@see ComponentMap} has no translation for, and their Sheaf
     * names.
     *
     * The map covers every `<flux:*>` tag the five starter kits write, which is
     * what a migration has to rename and no more. A switch is not among them —
     * the kit has no switch anywhere — so the one shape that wants one names it
     * here instead. `switch` is in Sheaf's own recorded registry, which is what
     * {@see Components} is.
     *
     * @var array<string, string>
     */
    private const array UNMAPPED = [
        self::SWITCH => 'x-ui.switch',
    ];

    public function __construct(private readonly Vocabulary $vocabulary, private readonly bool $sheaf = false) {}

    /**
     * The controls as the library this project is ending on spells them.
     */
    public static function for(?Vocabulary $vocabulary, bool $sheaf = false): self
    {
        return new self($vocabulary ?? (new FluxLibrary)->vocabulary(), $sheaf);
    }

    public function switch(): string
    {
        return $this->tag(self::SWITCH);
    }

    public function button(): string
    {
        return $this->tag(self::BUTTON);
    }

    public function radioGroup(): string
    {
        return $this->tag(self::RADIO_GROUP);
    }

    public function radio(): string
    {
        return $this->tag(self::RADIO);
    }

    /**
     * The button beside the one to press — Flux's `subtle`, Sheaf's `ghost`.
     *
     * A dark mode switch is chrome rather than an action, so it is drawn the way
     * the library draws a button nobody is meant to press first.
     */
    public function dropdown(): string
    {
        return $this->tag(self::DROPDOWN);
    }

    public function menu(): string
    {
        return $this->tag(self::MENU);
    }

    public function menuGroup(): string
    {
        return $this->tag(self::MENU_GROUP);
    }

    /**
     * A menu row that holds one of several values — Flux's, where a menu can.
     */
    public function menuRadio(): string
    {
        return $this->tag(self::MENU_RADIO);
    }

    public function menuItem(): string
    {
        return $this->tag(self::MENU_ITEM);
    }

    /**
     * The library these are spelled in, where it has stubs of its own.
     */
    public function library(): ?string
    {
        return $this->sheaf ? SheafLibrary::KEY : null;
    }

    public function quiet(): string
    {
        return $this->vocabulary->quietVariant;
    }

    /**
     * What a square, text-free button needs said, where the library has a word
     * for it — with the space in front of it, so a library without one leaves no
     * gap in the tag.
     */
    public function square(): string
    {
        return $this->sheaf ? '' : self::SQUARE;
    }

    /**
     * Everything a group of segments needs said.
     *
     * Flux reads `segmented` as a complete description. Sheaf reads it as the
     * pill background alone and defaults the rest the other way, so the two props
     * {@see ShapeSegmentedGroups} adds to a migrated group are written here too —
     * a control refit writes itself and one it carried across should come out the
     * same shape.
     */
    public function segmented(): string
    {
        return $this->sheaf
            ? implode(' ', [self::SEGMENTED, ...array_values(ShapeSegmentedGroups::SHAPE)])
            : self::SEGMENTED;
    }

    /**
     * One icon, as this library writes an icon.
     *
     * Flux resolves a bare name and has a tag per icon; Sheaf has one component
     * that takes the name as an attribute. Both are read off the vocabulary, which
     * is the same thing every icon rewrite in refit reads.
     */
    public function icon(string $name, string $classes = ''): string
    {
        $class = $classes === '' ? '' : ' class="'.$classes.'"';

        if ($this->vocabulary->dottedIconTag === null) {
            return sprintf(
                '<%s %s="%s"%s />',
                $this->vocabulary->iconTag,
                $this->vocabulary->iconTagAttribute,
                $name,
                $class,
            );
        }

        return sprintf('<%s%s%s />', $this->vocabulary->dottedIconTag, $name, $class);
    }

    /**
     * One of Flux's component names, as the target library spells it.
     *
     * Flux's own on a Flux run, and whatever the migration would have renamed it
     * to on a Sheaf one. A name the map has no answer for stays as it is, which
     * cannot happen for the three here and is still better than writing nothing.
     */
    private function tag(string $flux): string
    {
        if (! $this->sheaf) {
            return $flux;
        }

        return ComponentMap::tag($flux) ?? self::UNMAPPED[$flux] ?? $flux;
    }
}
