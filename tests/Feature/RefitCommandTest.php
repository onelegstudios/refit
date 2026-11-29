<?php

declare(strict_types=1);

use Onelegstudios\Refit\Blade\TagParser;
use Onelegstudios\Refit\Icons\IconStrategy;
use Onelegstudios\Refit\Project\ProjectDetector;
use Onelegstudios\Refit\Refit;

it('keeps every library and icon hint short enough to survive the prompt box', function (): void {
    // Both are select() prompts, whose info line is truncated to the box width.
    // The box is as wide as the longest label or the prompt's own title, so the
    // floor is Prompts' minimum width of 60 and the budget is 59 characters.
    // Over that and the hint is cut off mid-word - which is exactly what the
    // old `label — hint` option lines did to all six of these.
    $hints = array_merge(
        app(Refit::class)->libraryHints(),
        array_combine(
            array_map(fn (IconStrategy $case): string => $case->value, IconStrategy::cases()),
            array_map(fn (IconStrategy $case): string => $case->hint(), IconStrategy::cases()),
        ),
    );

    expect(array_keys(array_filter($hints, fn (string $hint): bool => mb_strlen($hint) > 59)))->toBe([])
        ->and(array_keys(array_filter($hints, fn (string $hint): bool => $hint === '')))->toBe([]);
});

it('offers each library by label alone, with the hint kept aside', function (): void {
    $refit = app(Refit::class);

    // The label is the row; the hint reaches the user through the info line.
    expect($refit->libraryOptions())->toBe([
        'flux' => 'Flux — keep the library the kit ships',
        'sheaf' => 'Sheaf UI — replace Flux entirely',
    ])->and(array_keys($refit->libraryHints()))->toBe(['flux', 'sheaf']);
});

it('refuses to run before install:features has settled the tree', function (): void {
    $root = copyFixture('livewire');

    app()->setBasePath($root);

    $this->artisan('refit', ['--force' => true])
        ->expectsOutputToContain('install:features')
        ->assertFailed();
});

it('refuses to run outside a clean git working tree', function (): void {
    useKit('livewire');

    $this->artisan('refit')
        ->expectsOutputToContain('git')
        ->assertFailed();
});

it('shows a plan and changes nothing on a dry run', function (): void {
    $root = useKit('livewire');
    $before = (string) file_get_contents($root.'/resources/css/app.css');

    $this->artisan('refit', [
        '--force' => true,
        '--dry-run' => true,
        '--answers' => json_encode(['icons' => 'heroicons', 'tasks' => ['remove-flux-pro-source']]),
    ])
        ->expectsOutputToContain('Refit will make')
        ->expectsOutputToContain('Dry run: nothing was changed.')
        ->assertSuccessful();

    expect(file_get_contents($root.'/resources/css/app.css'))->toBe($before)
        ->and(is_dir($root.'/resources/views/flux/icon'))->toBeTrue();
});

it('applies the answers it is given without prompting', function (): void {
    $root = useKit('livewire');

    $this->artisan('refit', [
        '--force' => true,
        '--answers' => json_encode(['icons' => 'lucide', 'tasks' => ['remove-flux-pro-source', 'partials-to-components']]),
    ])->assertSuccessful();

    expect(file_get_contents($root.'/resources/css/app.css'))->not->toContain('flux-pro')
        ->and(is_file($root.'/resources/views/components/head.blade.php'))->toBeTrue()
        ->and(is_file($root.'/resources/views/flux/icon/house.blade.php'))->toBeTrue();
});

it('asks a chosen task its own question before planning', function (): void {
    $root = useKit('livewire');

    $this->artisan('refit', ['--force' => true])
        ->expectsQuestion('Which component library should this project end up on?', 'flux')
        ->expectsQuestion('Add Flux Pro to this project?', false)
        ->expectsQuestion('The kit ships Heroicons with a few Lucide icons vendored in. What would you like?', 'keep')
        ->expectsQuestion('Which layout should the signed-in pages use?', 'sidebar')
        ->expectsQuestion('Which layout should the login and registration pages use?', 'simple')
        ->expectsQuestion('Which tasks would you like to run?', ['position-toasts'])
        ->expectsQuestion('Which corner should the toasts stack in?', 'bottom-left')
        ->expectsQuestion('Apply these changes?', true)
        ->expectsQuestion('Remove refit from this project now?', false)
        ->assertSuccessful();

    expect(file_get_contents($root.'/resources/views/layouts/app/sidebar.blade.php'))
        ->toContain('<flux:toast.group position="bottom start">');
});

it('asks what a guest\'s way in should show, and plans with the answer', function (): void {
    $root = useKit('livewire');

    $this->artisan('refit', ['--force' => true])
        ->expectsQuestion('Which component library should this project end up on?', 'flux')
        ->expectsQuestion('Add Flux Pro to this project?', false)
        ->expectsQuestion('The kit ships Heroicons with a few Lucide icons vendored in. What would you like?', 'keep')
        ->expectsQuestion('Which layout should the signed-in pages use?', 'sidebar')
        ->expectsQuestion('Which layout should the login and registration pages use?', 'simple')
        ->expectsQuestion('Which tasks would you like to run?', ['guests-in-app-layouts'])
        ->expectsQuestion('What should the log in and register buttons a guest gets show?', 'icon')
        ->expectsQuestion('Apply these changes?', true)
        ->expectsQuestion('Remove refit from this project now?', false)
        ->assertSuccessful();

    expect(file_get_contents($root.'/resources/views/layouts/app/sidebar.blade.php'))
        ->toContain('icon="arrow-right-end-on-rectangle" :aria-label="__(\'Log in\')"')
        ->not->toContain('{{ __(\'Log in\') }}');
});

it('spells a task\'s icon in the set the run is heading for, artwork and all', function (): void {
    $root = useKit('livewire');

    $this->artisan('refit', [
        '--force' => true,
        '--answers' => json_encode([
            'icons' => 'lucide',
            'tasks' => ['guests-in-app-layouts'],
            'guests-in-app-layouts' => ['show' => 'icon'],
        ]),
    ])->assertSuccessful();

    // `log-in` is in the kit nowhere, so the icon pass generates no override for
    // it and the task that names it has to bring the artwork itself — without
    // the file Flux draws its own Heroicon there instead.
    expect(file_get_contents($root.'/resources/views/layouts/app/sidebar.blade.php'))
        ->toContain('icon="log-in"')
        ->and(is_file($root.'/resources/views/flux/icon/log-in.blade.php'))->toBeTrue();
});

it('hands a task the answers --answers holds under its own key', function (): void {
    $root = useKit('livewire');

    $this->artisan('refit', [
        '--force' => true,
        '--answers' => json_encode([
            'icons' => 'keep',
            'tasks' => ['position-toasts'],
            'position-toasts' => ['corner' => 'top-left'],
        ]),
    ])->assertSuccessful();

    expect(file_get_contents($root.'/resources/views/layouts/app/sidebar.blade.php'))
        ->toContain('<flux:toast.group position="top start">');
});

it('throws the compiled views away once the run is otherwise done', function (): void {
    // Blade would otherwise go on serving a view it compiled before the rewrite,
    // and with `livewire/blaze` folding one component's source into another's
    // output, a stale copy is not even limited to the files refit touched.
    useKit('livewire');

    $this->artisan('refit', [
        '--force' => true,
        '--dry-run' => true,
        '--answers' => json_encode(['icons' => 'heroicons', 'tasks' => []]),
    ])
        ->expectsOutputToContain('Finish')
        ->expectsOutputToContain('run    php artisan view:clear (Clearing the compiled views)')
        ->assertSuccessful();
});

it('reports a plan with nothing in it rather than pretending to work', function (): void {
    useKit('livewire');

    $this->artisan('refit', [
        '--force' => true,
        '--answers' => json_encode(['icons' => 'keep', 'tasks' => []]),
    ])
        ->expectsOutputToContain('Nothing to do')
        ->assertSuccessful();
});

it('rejects malformed answers instead of guessing', function (): void {
    useKit('livewire');

    $this->artisan('refit', ['--force' => true, '--answers' => '{not-json}'])
        ->expectsOutputToContain('Could not read --answers')
        ->assertFailed();
});

it('deletes the published config when it is asked to remove itself', function (): void {
    $root = useKit('livewire');

    copy(dirname(__DIR__, 2).'/config/refit.php', $root.'/config/refit.php');

    $this->artisan('refit', ['--force' => true])
        ->expectsQuestion('Which component library should this project end up on?', 'flux')
        ->expectsQuestion('Add Flux Pro to this project?', false)
        ->expectsQuestion('The kit ships Heroicons with a few Lucide icons vendored in. What would you like?', 'keep')
        ->expectsQuestion('Which layout should the signed-in pages use?', 'sidebar')
        ->expectsQuestion('Which layout should the login and registration pages use?', 'simple')
        ->expectsQuestion('Which tasks would you like to run?', ['remove-flux-pro-source'])
        ->expectsQuestion('Apply these changes?', true)
        ->expectsQuestion('Remove refit from this project now?', true)
        ->expectsOutputToContain('Deleted config/refit.php.')
        ->assertSuccessful();

    expect(is_file($root.'/config/refit.php'))->toBeFalse();
});

it('leaves the published config alone when refit is staying', function (): void {
    $root = useKit('livewire');

    copy(dirname(__DIR__, 2).'/config/refit.php', $root.'/config/refit.php');

    $this->artisan('refit', ['--force' => true])
        ->expectsQuestion('Which component library should this project end up on?', 'flux')
        ->expectsQuestion('Add Flux Pro to this project?', false)
        ->expectsQuestion('The kit ships Heroicons with a few Lucide icons vendored in. What would you like?', 'keep')
        ->expectsQuestion('Which layout should the signed-in pages use?', 'sidebar')
        ->expectsQuestion('Which layout should the login and registration pages use?', 'simple')
        ->expectsQuestion('Which tasks would you like to run?', ['remove-flux-pro-source'])
        ->expectsQuestion('Apply these changes?', true)
        ->expectsQuestion('Remove refit from this project now?', false)
        ->assertSuccessful();

    expect(is_file($root.'/config/refit.php'))->toBeTrue();
});

it('leaves every view structurally intact after a full run', function (string $kit): void {
    $root = useKit($kit);

    $this->artisan('refit', [
        '--force' => true,
        '--answers' => json_encode([
            'icons' => 'lucide',
            'tasks' => ['partials-to-components', 'namespace-components', 'position-toasts', 'single-layout', 'flatten-layouts', 'remove-flux-pro-source', 'remove-flux-overrides'],
        ]),
    ])->assertSuccessful();

    $project = (new ProjectDetector)->detect($root);
    $dangling = [];

    foreach ($project->blades() as $path) {
        $source = $project->get($path);

        // Every anonymous component reference must resolve to a file that is
        // actually on disk after all the moving around.
        foreach (componentReferences($source) as $reference) {
            if (! $project->exists('resources/views/components/'.$reference.'.blade.php')) {
                $dangling[] = $path.' -> <x-'.str_replace('/', '.', $reference).'>';
            }
        }
    }

    expect($dangling)->toBe([]);
})->with(starterKits());

it('groups promoted partials along with everything else', function (): void {
    // Both structure tasks at once used to leave components/ half namespaced,
    // because the folder was read while the plan was built rather than run.
    $root = useKit('livewire');

    $this->artisan('refit', [
        '--force' => true,
        '--answers' => json_encode([
            'icons' => 'keep',
            'tasks' => ['partials-to-components', 'namespace-components'],
        ]),
    ])->assertSuccessful();

    expect(glob($root.'/resources/views/components/*.blade.php'))->toBe([])
        ->and(is_file($root.'/resources/views/components/layout/head.blade.php'))->toBeTrue()
        ->and(is_file($root.'/resources/views/components/settings/heading.blade.php'))->toBeTrue()
        ->and(is_file($root.'/resources/views/components/brand/logo.blade.php'))->toBeTrue()
        ->and(file_get_contents($root.'/resources/views/layouts/app/sidebar.blade.php'))
        ->toContain('<x-layout.head />');
});

/**
 * Anonymous component references in a template, as component paths.
 *
 * Blade's own `x-slot`, and the `x-namespace::view` form Livewire uses for its
 * page and layout views, are resolved differently and are not components here.
 *
 * @return list<string>
 */
function componentReferences(string $source): array
{
    $references = [];

    foreach ((new TagParser)->parse($source, 'x-') as $tag) {
        $name = substr($tag->name, 2);

        if ($name === 'slot' || str_contains($name, '::')) {
            continue;
        }

        $references[] = str_replace('.', '/', $name);
    }

    return array_values(array_unique($references));
}
