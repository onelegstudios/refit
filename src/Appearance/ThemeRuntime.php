<?php

declare(strict_types=1);

namespace Onelegstudios\Refit\Appearance;

use Onelegstudios\Refit\Contracts\Library;
use Onelegstudios\Refit\Libraries\FluxLibrary;
use Onelegstudios\Refit\Libraries\SheafLibrary;
use Onelegstudios\Refit\Plan\Actions\RebindAppearanceToTheme;

/**
 * How one library's JavaScript holds the appearance, and how to write to it.
 *
 * Light and dark is the one piece of the kit that lives in a runtime rather than
 * in a component, so it is the one piece a rename cannot carry across. Flux's
 * `$flux` and Sheaf's `$theme` line up property for property, and the write does
 * not: `setTheme()` is the only thing that persists the choice and puts `.dark`
 * on the document, where Flux took an assignment.
 *
 * So a switch refit writes is written against the runtime the project is ending
 * on rather than written in Flux and translated afterwards.
 * {@see RebindAppearanceToTheme} carries the kit's own controls across during a
 * migration, but it has no answer for a write by design, and reports one
 * instead.
 *
 * Which is what makes this a value object with one entry per library and no
 * fallback: a library refit knows nothing about is one whose dark mode it cannot
 * write.
 */
final class ThemeRuntime
{
    /**
     * Each library's runtime: the stored preference, the resolved boolean, and
     * the function a write goes through — null where a write is an assignment.
     *
     * @var array<string, array{string, string, string|null}>
     */
    private const array RUNTIMES = [
        FluxLibrary::KEY => ['$flux.appearance', '$flux.dark', null],
        SheafLibrary::KEY => ['$theme.storedTheme', '$theme.isResolvedToDark', '$theme.setTheme'],
    ];

    private function __construct(
        private readonly string $stored,
        private readonly string $resolved,
        private readonly ?string $setter,
    ) {}

    /**
     * The runtime of the library this project is ending on, or null for one refit
     * does not know.
     *
     * No target means nobody has asked the library question yet — a test, or a
     * task driven by hand. The kit ships Flux, so Flux is the honest assumption.
     */
    public static function for(?Library $target): ?self
    {
        $runtime = self::RUNTIMES[$target?->key() ?? FluxLibrary::KEY] ?? null;

        return $runtime === null ? null : new self(...$runtime);
    }

    /**
     * The appearance the reader chose — `light`, `dark` or `system`.
     */
    public function stored(): string
    {
        return $this->stored;
    }

    /**
     * Whether that currently resolves to dark, the system's own setting included.
     */
    public function resolved(): string
    {
        return $this->resolved;
    }

    /**
     * What binds a control that holds the appearance itself — a radio group's
     * three values — to the runtime.
     *
     * A model on its own is enough where a write is an assignment, because that
     * is what `x-model` does. Where it is a call it is not: assigning to Sheaf's
     * `storedTheme` updates the reactive object without persisting anything or
     * touching the document, so the model reads and a `change` listener beside it
     * puts the choice through the setter. Which is exactly the pair
     * {@see RebindAppearanceToTheme} leaves behind on a migrated control — a
     * group refit writes itself should come out bound the same way as one it
     * carried across.
     */
    public function model(): string
    {
        $model = 'x-model="'.$this->stored.'"';

        return $this->setter === null
            ? $model
            : $model.' x-on:change="'.$this->setter.'($event.target.value)"';
    }

    /**
     * The Alpine scope a two-state control is bound through, as `on`.
     *
     * A switch is a boolean and the appearance is three words, so something has
     * to translate between them. A getter and a setter is the shape that lets
     * the control stay `x-model="on"` in both libraries — and it goes on a
     * wrapper rather than on the control, because a library's own component
     * declares an `x-data` of its own and a second one passed in is a duplicate
     * attribute the parser drops.
     */
    public function binding(): string
    {
        return sprintf(
            '{ get on() { return %s }, set on(value) { %s } }',
            $this->resolved,
            $this->write("value ? 'dark' : 'light'"),
        );
    }

    /**
     * Store one named appearance, for a control whose rows each stand for one.
     */
    public function choose(string $mode): string
    {
        return $this->write("'".$mode."'");
    }

    /**
     * Swap whichever of light and dark is on screen for the other.
     *
     * Read off the resolved theme rather than the stored one, because the stored
     * one can be `system`: a reader on a dark laptop looking at a dark page and
     * pressing a switch means "make it light", and a toggle written against
     * `stored === 'dark'` would set dark, change nothing on screen, and look
     * broken.
     */
    public function toggle(): string
    {
        return $this->write($this->resolved." ? 'light' : 'dark'");
    }

    /**
     * Step light → dark → system → light.
     *
     * The stored preference this time, which is the point of the variant that
     * uses it: `system` is a third answer rather than a third appearance, so the
     * step has to read what was stored to know whether it is on it.
     */
    public function cycle(): string
    {
        return $this->write(sprintf(
            "%s === 'light' ? 'dark' : (%s === 'dark' ? 'system' : 'light')",
            $this->stored,
            $this->stored,
        ));
    }

    /**
     * One write of the appearance, however this library takes one.
     */
    private function write(string $expression): string
    {
        return $this->setter === null
            ? $this->stored.' = '.$expression
            : $this->setter.'('.$expression.')';
    }
}
