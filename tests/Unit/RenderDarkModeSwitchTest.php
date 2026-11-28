<?php

declare(strict_types=1);

use Onelegstudios\Refit\Plan\Actions\RenderDarkModeSwitch;
use Onelegstudios\Refit\Plan\Report;
use Onelegstudios\Refit\Project\ComponentStyle;
use Onelegstudios\Refit\Project\Project;
use Onelegstudios\Refit\Tasks\DarkModeSwitch;

/**
 * The foot of the kit's sidebar: a user menu on a line of its own, inside the
 * container that decides which shape goes above it.
 */
function sidebarSource(string $menu = '<x-desktop-user-menu class="hidden lg:block" :name="auth()->user()->name" />'): string
{
    return implode("\n", [
        '<flux:sidebar sticky collapsible="mobile">',
        '    <flux:sidebar.header>',
        '        <x-app-logo :sidebar="true" />',
        '    </flux:sidebar.header>',
        '',
        '    <flux:sidebar.nav>',
        '        <flux:sidebar.item icon="home" :href="route(\'dashboard\')">Dashboard</flux:sidebar.item>',
        '    </flux:sidebar.nav>',
        '',
        '    '.$menu,
        '</flux:sidebar>',
        '',
    ]);
}

/**
 * The other shell: the same menu at the end of a bar.
 */
function headerSource(string $tag = 'flux:header'): string
{
    return implode("\n", [
        '<'.$tag.' container>',
        '    <flux:navbar>',
        '        <flux:navbar.item icon="layout-grid">Dashboard</flux:navbar.item>',
        '    </flux:navbar>',
        '',
        '    <x-desktop-user-menu />',
        '</'.$tag.'>',
        '',
    ]);
}

function placeSwitch(string $source, ?Report $report = null, string $path = 'resources/views/layouts/app/sidebar.blade.php'): string
{
    $action = new RenderDarkModeSwitch;
    $project = new Project(
        root: sys_get_temp_dir(),
        componentStyle: ComponentStyle::SingleFile,
        features: [],
        libraries: [],
        chiselPending: false,
    );

    return (fn (): string => $this->transform($source, $path, $project, $report ?? new Report))->call($action);
}

it('renders the switch above the user menu, indented to sit with it', function (): void {
    expect(placeSwitch(sidebarSource()))->toContain(implode("\n", [
        '    </flux:sidebar.nav>',
        '',
        '    <x-dark-mode-switch variant="segmented" class="w-full" />',
        '',
        '    <x-desktop-user-menu class="hidden lg:block" :name="auth()->user()->name" />',
    ]));
});

it('gives each shell the shape that suits it', function (): void {
    // A column with a row's width going spare takes the segmented control, across
    // it. A bar with other people's icons in it takes the one-icon button.
    expect(placeSwitch(sidebarSource()))->toContain('<x-dark-mode-switch variant="segmented" class="w-full" />')
        ->and(placeSwitch(headerSource()))->toContain('<x-dark-mode-switch variant="cycle" />');
});

it('reads the shell off the container rather than off the tag it is spelled with', function (): void {
    // The Sheaf stubs write the same two shells in Sheaf's components, and a
    // third library would write a third thing.
    expect(placeSwitch(headerSource('x-ui.header')))->toContain('<x-dark-mode-switch variant="cycle" />');
});

it('is not fooled by a container whose name only starts the same way', function (): void {
    // <flux:sidebar.header> is neither a sidebar nor a header, and it is closed
    // long before the menu either way.
    expect(placeSwitch(sidebarSource()))->not->toContain('variant="cycle"');
});

it('says nothing about the shape where it cannot tell which shell it is in', function (): void {
    // Which leaves the component's own default, because a placement refit cannot
    // read is one it should not be dressing.
    $loose = "<div>\n    <x-desktop-user-menu />\n</div>\n";

    expect(placeSwitch($loose))->toContain('<x-dark-mode-switch />');
});

it('finds the user menu through whatever folder it has been moved into', function (): void {
    expect(placeSwitch(sidebarSource('<x-layout.desktop-user-menu />')))
        ->toContain("    <x-dark-mode-switch variant=\"segmented\" class=\"w-full\" />\n\n    <x-layout.desktop-user-menu />");
});

it('places one switch per menu, so both app shells get one', function (): void {
    $both = sidebarSource()."\n".headerSource();
    $placed = placeSwitch($both);

    expect(substr_count($placed, '<x-dark-mode-switch'))->toBe(2)
        ->and($placed)->toContain('variant="segmented"')
        ->toContain('variant="cycle"');
});

it('leaves a view that already renders a switch alone, whatever it is called there', function (): void {
    $placed = placeSwitch(sidebarSource());
    $namespaced = str_replace('<x-dark-mode-switch />', '<x-layout.dark-mode-switch />', $placed);

    expect(placeSwitch($placed))->toBe($placed)
        ->and(placeSwitch($namespaced))->toBe($namespaced);
});

it('leaves a view with no user menu in it alone', function (): void {
    $source = "<flux:header>\n    <flux:spacer />\n</flux:header>\n";

    expect(placeSwitch($source))->toBe($source);
});

it('writes the switch in front of a menu that shares its line', function (): void {
    $source = "<flux:header><x-desktop-user-menu /></flux:header>\n";

    expect(placeSwitch($source))
        ->toBe("<flux:header><x-dark-mode-switch variant=\"cycle\" /> <x-desktop-user-menu /></flux:header>\n");
});

it('says so when it found nowhere to put the switch', function (): void {
    $report = new Report;
    $action = new RenderDarkModeSwitch;

    (fn () => $this->finish($report))->call($action);

    expect(implode("\n", $report->warnings()))
        ->toContain('Could not find the user menu')
        ->toContain('<x-'.DarkModeSwitch::COMPONENT.' />');
});

it('says nothing once it has placed one', function (): void {
    $report = new Report;
    $action = new RenderDarkModeSwitch;
    $project = new Project(
        root: sys_get_temp_dir(),
        componentStyle: ComponentStyle::SingleFile,
        features: [],
        libraries: [],
        chiselPending: false,
    );

    (function () use ($project, $report): void {
        $this->transform(sidebarSource(), 'resources/views/layouts/app/sidebar.blade.php', $project, $report);
        $this->finish($report);
    })->call($action);

    expect($report->warnings())->toBe([]);
});
