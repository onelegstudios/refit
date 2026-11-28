<?php

declare(strict_types=1);

use Onelegstudios\Refit\Appearance\SwitchComponent;
use Onelegstudios\Refit\Appearance\SwitchControls;
use Onelegstudios\Refit\Appearance\SwitchVariant;
use Onelegstudios\Refit\Appearance\ThemeRuntime;
use Onelegstudios\Refit\Contracts\Library;
use Onelegstudios\Refit\Libraries\FluxLibrary;
use Onelegstudios\Refit\Libraries\SheafLibrary;
use Onelegstudios\Refit\Tasks\DarkModeSwitch;

/**
 * The component written out, bound to a library's runtime and wearing a set of
 * icon names — which is everything the stubs are filled in with.
 *
 * Every shape is in the file whichever is passed; the variant is the one the
 * component's own prop falls back to.
 *
 * @param  array<string, string>  $icons
 */
function switchComponent(
    SwitchVariant $variant = SwitchVariant::Toggle,
    ?object $library = null,
    array $icons = DarkModeSwitch::ICONS,
): string {
    $library = $library ?? new FluxLibrary;
    $runtime = ThemeRuntime::for($library);

    expect($runtime)->not->toBeNull();

    $controls = SwitchControls::for($library->vocabulary(), $library instanceof SheafLibrary);

    return (new SwitchComponent($variant, $runtime, $controls, $icons))->render();
}

it('writes every shape into the one component, with no token left in it', function (SwitchVariant $variant): void {
    foreach ([new FluxLibrary, new SheafLibrary] as $library) {
        $component = switchComponent($variant, $library);

        expect($component)->not->toMatch('/\{(stored|resolved|toggle|cycle|choose:|icon:|default|shapes)\}/');

        foreach (SwitchVariant::cases() as $shape) {
            expect($component)->toContain("@case('".$shape->value."')");
        }
    }
})->with(SwitchVariant::cases());

it('makes the shape that was picked the prop\'s default, and the fallback of the switch', function (): void {
    $component = switchComponent(SwitchVariant::Segmented);

    expect($component)->toContain("@props(['variant' => 'segmented'])")
        // Stacked onto its own case, so a variant the component has never heard
        // of renders the shape the project picked rather than nothing at all.
        ->toContain("    @case('segmented')\n    @default\n")
        ->and(substr_count($component, '@default'))->toBe(1)
        ->and(substr_count($component, '@break'))->toBe(count(SwitchVariant::cases()));
});

it('leaves the cases in the order the shapes are declared in, whichever is the default', function (): void {
    $order = array_map(fn (SwitchVariant $shape): string => "@case('".$shape->value."')", SwitchVariant::cases());

    foreach (SwitchVariant::cases() as $variant) {
        $component = switchComponent($variant);
        $positions = array_map(fn (string $case): int => (int) strpos($component, $case), $order);
        $sorted = $positions;
        sort($sorted);

        expect($positions)->toBe($sorted);
    }
});

it('builds every shape out of the library\'s own components', function (): void {
    // Flux's, on a project staying with Flux: its switch, its button in the
    // variant it draws a quiet one in, and the segmented radio group the kit's
    // own appearance page is written in.
    expect(switchComponent(SwitchVariant::Toggle))
        ->toContain('<flux:switch x-model="on"')
        ->toContain('<flux:button x-data variant="subtle" square')
        ->toContain('<flux:radio.group')
        ->toContain('variant="segmented" size="sm"')
        ->toContain('<flux:radio value="system" icon="computer-desktop"')
        // And its menu, for the shape that keeps the three appearances behind
        // one button.
        ->toContain('<flux:dropdown x-data')
        ->toContain('<flux:menu.radio.group x-model="$flux.appearance">')
        ->toContain('<flux:menu.radio value="dark">');
});

it('writes a library its own copy of a shape it composes differently', function (): void {
    // Sheaf takes a dropdown's trigger and panel as named slots, and its menu
    // rows are items rather than a radio group — which no renaming produces, so
    // that shape has a stub of its own beside the shared one.
    expect(switchComponent(SwitchVariant::Cycle, new SheafLibrary))
        ->toContain('<x-ui.dropdown x-data position="bottom-start" portal')
        ->toContain('<x-slot:button>')
        ->toContain('<x-ui.dropdown.item icon="moon" @click="$theme.setTheme(\'dark\')">')
        ->not->toContain('x-ui.menu');

    expect(switchComponent(SwitchVariant::Cycle))
        ->toContain('<flux:menu>')
        ->not->toContain('x-slot:button');
});

it('builds them out of Sheaf\'s where the run is heading there', function (): void {
    $component = switchComponent(SwitchVariant::Toggle, new SheafLibrary);

    expect($component)
        ->toContain('<x-ui.switch x-model="on"')
        ->toContain('<x-ui.button x-data variant="ghost" @click=')
        ->toContain('<x-ui.radio.item value="system"')
        // What ShapeSegmentedGroups adds to a group it migrates, because Sheaf
        // reads `segmented` as the pill alone and defaults the rest the other
        // way round.
        ->toContain('variant="segmented" size="sm" direction="horizontal" :indicator="false"')
        // And no `square`: Flux has a prop for a text-free button and Sheaf does
        // not, and a prop a library cannot read is a stray HTML attribute.
        ->not->toContain('variant="ghost" square')
        ->not->toContain('flux:');
});

it('binds a Flux project to Flux\'s own magic, writing the appearance by assignment', function (): void {
    expect(switchComponent(SwitchVariant::Toggle))
        ->toContain('x-data="{ get on() { return $flux.dark }, set on(value) { $flux.appearance = value ? \'dark\' : \'light\' } }"')
        ->toContain('x-model="$flux.appearance"')
        ->toContain('@click="$flux.appearance = $flux.dark ? \'light\' : \'dark\'"');
});

it('binds a Sheaf project to $theme, where writing the appearance is a call', function (): void {
    // Assigning to `storedTheme` would move the control and persist nothing,
    // which is why Sheaf's runtime has a setter at all — and why the radio group
    // carries the same change listener the migration leaves on a group it
    // carried across.
    expect(switchComponent(SwitchVariant::Segmented, new SheafLibrary))
        ->toContain('x-model="$theme.storedTheme" x-on:change="$theme.setTheme($event.target.value)"')
        ->toContain('set on(value) { $theme.setTheme(value ? \'dark\' : \'light\') }')
        ->toContain('@click="$theme.setTheme($theme.isResolvedToDark ? \'light\' : \'dark\')"')
        ->not->toContain('$flux');
});

it('steps through all three appearances, reading the stored one rather than the painted one', function (): void {
    expect(switchComponent(SwitchVariant::Cycle))->toContain(
        '@click="$flux.appearance = $flux.appearance === \'light\' ? \'dark\' : ($flux.appearance === \'dark\' ? \'system\' : \'light\')"',
    );
});

it('writes an icon the way each library writes one', function (): void {
    expect(switchComponent(SwitchVariant::Toggle))
        ->toContain('<flux:icon.sun class="size-4 shrink-0 text-zinc-500 dark:text-zinc-400" />')
        ->toContain('<flux:icon.moon class="size-4 shrink-0 text-zinc-500 dark:text-zinc-400" />')
        // And as a bare name where it is a component's own prop rather than a
        // tag of its own.
        ->toContain('<flux:radio value="light" icon="sun"');

    $phosphor = ['light' => 'ps:sun', 'dark' => 'ps:moon', 'system' => 'ps:desktop'];

    expect(switchComponent(SwitchVariant::Toggle, new SheafLibrary, $phosphor))
        ->toContain('<x-ui.icon name="ps:sun" class="size-4 shrink-0 text-zinc-500 dark:text-zinc-400" />')
        ->not->toContain('flux:');
});

it('carries the appearance a two-state shape cannot reach, in the shapes that can', function (): void {
    // The shell wears a button, which stores light or dark — and `system` is a
    // prop away rather than another run away, because the shapes that offer it
    // came with it.
    expect(switchComponent(SwitchVariant::Button))
        ->toContain(DarkModeSwitch::ICONS[DarkModeSwitch::DARK])
        ->toContain('value="'.DarkModeSwitch::SYSTEM.'"');
});

it('refuses to write the component without an icon for every appearance', function (): void {
    // Even for a two-state default: the shapes that reach `system` are in the
    // file whichever shape the shell wears.
    switchComponent(SwitchVariant::Toggle, new FluxLibrary, ['light' => 'sun', 'dark' => 'moon']);
})->throws(RuntimeException::class, 'no icon for [system]');

it('knows no runtime for a library it has never seen', function (): void {
    $library = Mockery::mock(Library::class);
    $library->shouldReceive('key')->andReturn('nobody');

    expect(ThemeRuntime::for($library))->toBeNull();
});

it('takes Flux as given where no library has been chosen', function (): void {
    expect(ThemeRuntime::for(null)?->stored())->toBe('$flux.appearance');
});
