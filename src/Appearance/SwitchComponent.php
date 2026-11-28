<?php

declare(strict_types=1);

namespace Onelegstudios\Refit\Appearance;

use Onelegstudios\Refit\Tasks\DarkModeSwitch;
use RuntimeException;

/**
 * The dark mode switch, written out as the Blade component refit installs.
 *
 * Every shape goes into the one file, whichever was chosen. The choice is the
 * default of a `variant` prop rather than the only thing installed, because a
 * component is not a decision that should need running refit again to revisit:
 * the shell wears the shape that was picked, a second placement can ask for
 * another one by name, and changing your mind is a word in `@props`. A shape
 * nobody wants is a `@case` to delete, which is a smaller thing to do than to
 * undo.
 *
 * The shapes themselves live in `stubs/dark-mode-switch` rather than in PHP
 * strings, because they are markup and markup is better read as markup — the
 * same reason Sheaf's chrome is written from stubs. One stub per shape, and a
 * wrapper stub holding the prop and the `@switch` they are composed into.
 *
 * What a stub does not know is the handful of things the run around it decides,
 * so each is left as a token:
 *
 *     {stored}            the stored appearance, as this library's runtime holds it
 *     {resolved}          whether that resolves to dark
 *     {toggle}            swap light and dark
 *     {cycle}             step light → dark → system
 *     {model}             bind a control that holds the appearance itself
 *     {binding}           the Alpine scope a two-state control is bound through
 *     {choose:dark}       store one named appearance
 *     {switch} {button} {radiogroup} {radio}   the library's own components
 *     {dropdown} {menu} {menugroup} {menuradio} {menuitem}   and its menu's
 *     {quiet} {square} {segmented}             the props they are asked for
 *     {icon:dark:size-4}  the icon for an appearance, in this run's set and library
 *     {name:dark}         the same icon as a bare name, for a prop that takes one
 *
 * {@see ThemeRuntime} answers the bindings, so a stub is written once and comes
 * out bound to Flux's `$flux` or Sheaf's `$theme`. {@see SwitchControls} answers
 * the components, so the same stub is written in Flux's tags or Sheaf's. The
 * icons are named by the task, which has already translated them into whichever
 * set the run is heading for — so a stub names an *appearance* and never an
 * icon, and a Lucide run gets `monitor` where a Heroicons one gets
 * `computer-desktop`.
 *
 * What is left in a stub is the markup no library ships: the row a switch sits
 * in between its icons, and the spans that swap one icon for another.
 *
 * @see DarkModeSwitch
 */
final class SwitchComponent
{
    /**
     * The stub the shapes are composed into: the prop, and the switch over it.
     */
    private const string WRAPPER = 'component.blade.php.stub';

    /**
     * What one shape's markup is indented by, to sit inside its `@case`.
     */
    private const string INDENT = '        ';

    /**
     * @param  SwitchVariant  $default  the shape the prop falls back to, which is the one that was chosen
     * @param  array<string, string>  $icons  appearance => the icon name it wears, in this run's set
     */
    public function __construct(
        private readonly SwitchVariant $default,
        private readonly ThemeRuntime $runtime,
        private readonly SwitchControls $controls,
        private readonly array $icons,
        private readonly string $stubDirectory = __DIR__.'/../../stubs/dark-mode-switch',
    ) {}

    /**
     * The component's source, ready to be written to the project.
     */
    public function render(): string
    {
        return str_replace(
            ['{default}', '{shapes}'],
            [$this->default->value, $this->shapes()],
            $this->stub(self::WRAPPER),
        );
    }

    /**
     * Every shape, as the branches of the component's `@switch`.
     */
    private function shapes(): string
    {
        return implode("\n\n", array_map(
            fn (SwitchVariant $variant): string => $this->shape($variant),
            SwitchVariant::cases(),
        ));
    }

    /**
     * One shape, under the name it is asked for by.
     *
     * The chosen shape carries `@default` as well as its own name, so a variant
     * the component has never heard of renders the shape the project picked
     * rather than nothing at all. The cases stay in the order the shapes are
     * declared in either way, so which one is the default is read off `@props`
     * rather than off the order of the file.
     */
    private function shape(SwitchVariant $variant): string
    {
        $lines = ["    @case('".$variant->value."')"];

        if ($variant === $this->default) {
            $lines[] = '    @default';
        }

        $lines[] = $this->indent($this->fill($this->shapeStub($variant)));
        $lines[] = '';
        $lines[] = self::INDENT.'@break';

        return implode("\n", $lines);
    }

    /**
     * One shape's stub, with everything the run decides filled in.
     */
    private function fill(string $stub): string
    {
        $filled = (string) preg_replace_callback(
            '/\{icon:([a-z]+)(?::([^}]*))?\}/',
            fn (array $matches): string => $this->icon($matches[1], $matches[2] ?? ''),
            $stub,
        );

        $filled = (string) preg_replace_callback(
            '/\{choose:([a-z]+)\}/',
            fn (array $matches): string => $this->runtime->choose($matches[1]),
            $filled,
        );

        $filled = (string) preg_replace_callback(
            '/\{name:([a-z]+)\}/',
            fn (array $matches): string => $this->name($matches[1]),
            $filled,
        );

        return str_replace(
            [
                '{stored}', '{resolved}', '{toggle}', '{cycle}', '{model}', '{binding}',
                '{switch}', '{button}', '{radiogroup}', '{radio}',
                '{dropdown}', '{menugroup}', '{menuradio}', '{menuitem}', '{menu}',
                '{quiet}', '{square}', '{segmented}',
            ],
            [
                $this->runtime->stored(),
                $this->runtime->resolved(),
                $this->runtime->toggle(),
                $this->runtime->cycle(),
                $this->runtime->model(),
                $this->runtime->binding(),
                $this->controls->switch(),
                $this->controls->button(),
                $this->controls->radioGroup(),
                $this->controls->radio(),
                $this->controls->dropdown(),
                $this->controls->menuGroup(),
                $this->controls->menuRadio(),
                $this->controls->menuItem(),
                $this->controls->menu(),
                $this->controls->quiet(),
                $this->controls->square(),
                $this->controls->segmented(),
            ],
            $filled,
        );
    }

    /**
     * One appearance's icon, drawn as this library draws one.
     */
    private function icon(string $mode, string $classes): string
    {
        return $this->controls->icon($this->name($mode), $classes);
    }

    /**
     * One appearance's icon as a bare name, for a component that takes one.
     *
     * A segment wears its icon through the radio's own `icon` prop rather than
     * as a tag in its slot, which is both how the kit's appearance page writes it
     * and what keeps the segment icon-only: a slot with anything in it, a
     * screen-reader label included, is content the segment lays out beside it.
     */
    private function name(string $mode): string
    {
        return $this->icons[$mode] ?? throw new RuntimeException(
            "The dark mode switch has no icon for [{$mode}].",
        );
    }

    /**
     * A block of markup moved in far enough to sit inside a `@case`.
     *
     * Blank lines are left blank rather than padded out with the indent, so the
     * file has no trailing whitespace for the formatter to take back off.
     */
    private function indent(string $block): string
    {
        $lines = array_map(
            static fn (string $line): string => $line === '' ? '' : self::INDENT.$line,
            explode("\n", rtrim($block, "\n")),
        );

        return implode("\n", $lines);
    }

    /**
     * One shape's stub: the library's own copy where it has one.
     *
     * Most shapes are the same markup in a different set of tag names, which is
     * what {@see SwitchControls} is for. A few are not — a Sheaf dropdown takes
     * its trigger and its panel as named slots, which no renaming produces — and
     * those get a stub per library beside the shared one.
     */
    private function shapeStub(SwitchVariant $variant): string
    {
        $library = $this->controls->library();

        if ($library !== null && is_file($this->stubDirectory.'/'.$variant->stub($library))) {
            return $this->stub($variant->stub($library));
        }

        return $this->stub($variant->stub());
    }

    private function stub(string $name): string
    {
        $path = $this->stubDirectory.'/'.$name;
        $contents = @file_get_contents($path);

        if ($contents === false) {
            throw new RuntimeException("Unable to read the dark mode switch stub at [{$path}].");
        }

        return $contents;
    }
}
