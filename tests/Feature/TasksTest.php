<?php

declare(strict_types=1);

use Onelegstudios\Refit\Avatar\Uploader;
use Onelegstudios\Refit\Contracts\Library;
use Onelegstudios\Refit\Contracts\Task;
use Onelegstudios\Refit\Icons\IconStrategy;
use Onelegstudios\Refit\Libraries\Flux\OverrideGenerator;
use Onelegstudios\Refit\Libraries\FluxLibrary;
use Onelegstudios\Refit\Libraries\SheafLibrary;
use Onelegstudios\Refit\Plan\Actions\ResolveAvatarUrl;
use Onelegstudios\Refit\Plan\Applier;
use Onelegstudios\Refit\Plan\Plan;
use Onelegstudios\Refit\Plan\Report;
use Onelegstudios\Refit\Project\Feature;
use Onelegstudios\Refit\Project\Project;
use Onelegstudios\Refit\Project\ProjectDetector;
use Onelegstudios\Refit\Questions\Answers;
use Onelegstudios\Refit\Refit;
use Onelegstudios\Refit\Tasks\DarkModeSwitch;
use Onelegstudios\Refit\Tasks\FlattenLayouts;
use Onelegstudios\Refit\Tasks\IconButtons;
use Onelegstudios\Refit\Tasks\IconSettings;
use Onelegstudios\Refit\Tasks\KeepOneLayout;
use Onelegstudios\Refit\Tasks\LoginLinks;
use Onelegstudios\Refit\Tasks\MoveAuthViewsOutOfPages;
use Onelegstudios\Refit\Tasks\MoveComponentsOutOfPages;
use Onelegstudios\Refit\Tasks\NamespaceComponents;
use Onelegstudios\Refit\Tasks\OpenLayoutsToGuests;
use Onelegstudios\Refit\Tasks\PositionToasts;
use Onelegstudios\Refit\Tasks\ProfileImage;
use Onelegstudios\Refit\Tasks\PromotePartialsToComponents;
use Onelegstudios\Refit\Tasks\RemoveFluxOverrides;
use Onelegstudios\Refit\Tasks\RemoveFluxProSource;

/**
 * Run one task against a throwaway copy of a fixture.
 *
 * @return array{Project, Report}
 */
function runTask(Task $task, string $kit): array
{
    $root = copyFixture($kit);
    $project = (new ProjectDetector)->detect($root);
    $plan = new Plan;
    $report = new Report;

    $task->contribute($plan, $project, $report);

    (new Applier)->apply($plan, $project, $report);

    return [$project, $report];
}

it('registers the configured tasks', function (): void {
    $refit = app(Refit::class);

    expect(array_map(fn (Task $task): string => $task->key(), $refit->tasks()))
        ->toBe([
            'partials-to-components',
            'auth-views-out-of-pages',
            'components-out-of-pages',
            'dark-mode-switch',
            'profile-image',
            'namespace-components',
            'position-toasts',
            'icon-settings',
            'single-layout',
            'flatten-layouts',
            'guests-in-app-layouts',
            'icon-buttons',
            'login-links',
            'remove-flux-pro-source',
            'remove-flux-overrides',
        ]);
});

it('keeps every hint short enough to survive the prompt box', function (): void {
    // The hint rides on the bottom edge of the multiselect box, which Prompts
    // truncates to the box width. The width is set by the longest label on
    // offer, so the narrowest box a real kit draws is the budget: 45 characters.
    // Over that and the hint is cut off mid-word, taking the "N selected"
    // counter with it, since both share one string.
    $long = array_filter(
        app(Refit::class)->tasks(),
        fn (Task $task): bool => mb_strlen($task->hint()) > 45,
    );

    expect(array_map(fn (Task $task): string => $task->key(), $long))->toBe([]);
});

it('offers a hint for every task it offers', function (): void {
    $refit = app(Refit::class);
    $project = detectFixture('livewire')->targeting(new FluxLibrary);

    expect($refit->hints($project))->toHaveCount(count($refit->tasksFor($project)))
        ->and(array_filter($refit->hints($project), fn (string $hint): bool => $hint === ''))->toBe([]);
});

it('only offers tasks that fit the detected kit', function (): void {
    $refit = app(Refit::class);
    $project = detectFixture('livewire')->targeting(new FluxLibrary);
    $keys = array_map(fn (Task $task): string => $task->key(), $refit->tasksFor($project));

    expect($keys)->toContain('partials-to-components')
        ->and($keys)->toContain('remove-flux-pro-source');
});

it('stops offering the Flux Pro cleanup once the project is leaving Flux', function (): void {
    $refit = app(Refit::class);
    $sheaf = array_map(
        fn (Task $task): string => $task->key(),
        $refit->tasksFor(detectFixture('livewire')->targeting(new SheafLibrary)),
    );

    // The whole stylesheet reference goes in Flux's teardown, and trimming one
    // @source line off a file that is losing both would only be confusing.
    expect($sheaf)->not->toContain('remove-flux-pro-source')
        ->and($sheaf)->not->toContain('remove-flux-overrides');
});

it('turns partials into components and rewrites the includes', function (): void {
    [$project] = runTask(new PromotePartialsToComponents, 'livewire');

    expect($project->exists('resources/views/components/head.blade.php'))->toBeTrue()
        ->and($project->exists('resources/views/partials/head.blade.php'))->toBeFalse()
        ->and($project->get('resources/views/layouts/app/sidebar.blade.php'))
        ->toContain('<x-head />')
        ->not->toContain("@include('partials.head')");
});

it('removes the emptied partials directory', function (string $kit): void {
    [$project, $report] = runTask(new PromotePartialsToComponents, $kit);

    expect($project->exists('resources/views/partials'))->toBeFalse()
        ->and($report->notes())->toContain('Removed the now empty resources/views/partials directory');
})->with(starterKits());

it('keeps the partials directory when something unplanned is left in it', function (): void {
    $root = copyFixture('livewire');
    $project = (new ProjectDetector)->detect($root);
    $plan = new Plan;
    $report = new Report;

    (new PromotePartialsToComponents)->contribute($plan, $project, $report);

    file_put_contents($project->path('resources/views/partials/notes.md'), 'keep me');

    (new Applier)->apply($plan, $project, $report);

    expect($project->exists('resources/views/partials/notes.md'))->toBeTrue()
        ->and($report->warnings())
        ->toContain('Left [resources/views/partials] in place — it still holds notes.md.');
});

it('leaves no partial include behind', function (string $kit): void {
    [$project] = runTask(new PromotePartialsToComponents, $kit);

    foreach ($project->blades() as $path) {
        expect($project->get($path))->not->toContain("@include('partials.");
    }
})->with(starterKits());

it('moves the auth views out of pages', function (string $kit): void {
    [$project] = runTask(new MoveAuthViewsOutOfPages, $kit);

    expect($project->exists('resources/views/auth/login.blade.php'))->toBeTrue()
        ->and($project->exists('resources/views/auth/reset-password.blade.php'))->toBeTrue()
        ->and($project->exists('resources/views/pages/auth'))->toBeFalse();
})->with(['livewire', 'livewire-teams']);

it('points Fortify at the moved views', function (): void {
    [$project] = runTask(new MoveAuthViewsOutOfPages, 'livewire');

    expect($project->get('app/Providers/FortifyServiceProvider.php'))
        ->toContain("view('auth.login')")
        ->toContain("view('auth.forgot-password')")
        ->not->toContain('pages::auth.');
});

it('leaves the Livewire pages in the pages directory', function (): void {
    [$project] = runTask(new MoveAuthViewsOutOfPages, 'livewire');

    expect($project->get('resources/views/pages/settings/⚡profile.blade.php'))
        ->toContain('<x-pages::settings.layout');
});

it('is not offered to a kit that keeps its auth views elsewhere', function (string $kit): void {
    expect((new MoveAuthViewsOutOfPages)->appliesTo(detectFixture($kit)))->toBeFalse();
})->with(['livewire-class-components', 'livewire-workos', 'livewire-workos-teams']);

it('moves the class-component views when it is pointed at them', function (): void {
    [$project] = runTask(
        new MoveAuthViewsOutOfPages('resources/views/livewire/auth', 'livewire.auth.'),
        'livewire-class-components',
    );

    expect($project->exists('resources/views/auth/login.blade.php'))->toBeTrue()
        ->and($project->exists('resources/views/livewire/auth'))->toBeFalse()
        ->and($project->get('app/Providers/FortifyServiceProvider.php'))
        ->toContain("view('auth.login')")
        ->not->toContain('livewire.auth.');
});

it('has nothing left to move once the auth views have gone', function (): void {
    [$project] = runTask(new MoveAuthViewsOutOfPages, 'livewire');

    expect((new MoveAuthViewsOutOfPages)->appliesTo($project))->toBeFalse();
});

it('moves the components no route points at out of pages', function (): void {
    [$project] = runTask(new MoveComponentsOutOfPages, 'livewire');

    expect($project->exists('resources/views/components/settings/⚡delete-user-form.blade.php'))->toBeTrue()
        ->and($project->exists('resources/views/components/settings/⚡delete-user-modal.blade.php'))->toBeTrue()
        ->and($project->exists('resources/views/components/settings/⚡two-factor-setup-modal.blade.php'))->toBeTrue()
        ->and($project->exists('resources/views/components/settings/two-factor/⚡recovery-codes.blade.php'))->toBeTrue()
        ->and($project->exists('resources/views/pages/settings/⚡delete-user-form.blade.php'))->toBeFalse();
});

it('leaves the pages a route does point at where they are', function (): void {
    [$project] = runTask(new MoveComponentsOutOfPages, 'livewire');

    expect($project->exists('resources/views/pages/settings/⚡profile.blade.php'))->toBeTrue()
        ->and($project->exists('resources/views/pages/settings/⚡appearance.blade.php'))->toBeTrue()
        ->and($project->exists('resources/views/pages/settings/⚡security.blade.php'))->toBeTrue()
        ->and($project->get('routes/settings.php'))->toContain("'pages::settings.profile'");
});

it('drops the namespace from every reference to a moved component', function (): void {
    [$project] = runTask(new MoveComponentsOutOfPages, 'livewire');

    expect($project->get('resources/views/pages/settings/⚡profile.blade.php'))
        ->toContain('<livewire:settings.delete-user-form />')
        ->and($project->get('resources/views/pages/settings/⚡security.blade.php'))
        ->toContain('<livewire:settings.two-factor.recovery-codes')
        ->toContain('<livewire:settings.two-factor-setup-modal')
        ->and($project->get('resources/views/components/settings/⚡delete-user-form.blade.php'))
        ->toContain('<livewire:settings.delete-user-modal />');
});

it('moves the settings layout to where the class-component kit keeps it', function (): void {
    [$project] = runTask(new MoveComponentsOutOfPages, 'livewire');

    expect($project->exists('resources/views/components/settings/layout.blade.php'))->toBeTrue()
        ->and($project->get('resources/views/pages/settings/⚡profile.blade.php'))
        ->toContain('<x-settings.layout')
        ->toContain('</x-settings.layout>')
        ->not->toContain('x-pages::');
});

it('repoints the component names the kit names as strings', function (): void {
    [$project] = runTask(new MoveComponentsOutOfPages, 'livewire');

    expect($project->get('tests/Feature/Settings/ProfileUpdateTest.php'))
        ->toContain("Livewire::test('settings.delete-user-modal')")
        ->toContain("Livewire::test('pages::settings.profile')");
});

it('removes a folder that held nothing but components', function (): void {
    [$project] = runTask(new MoveComponentsOutOfPages, 'livewire');

    expect($project->exists('resources/views/pages/settings/two-factor'))->toBeFalse()
        ->and($project->exists('resources/views/pages/settings'))->toBeTrue();
});

it('leaves a section no route points into alone', function (): void {
    [$project, $report] = runTask(new MoveComponentsOutOfPages, 'livewire');

    expect($project->exists('resources/views/pages/auth/login.blade.php'))->toBeTrue()
        ->and($report->warnings())->toBe([]);
});

it('sorts the team modals out from the two routed team pages', function (): void {
    [$project] = runTask(new MoveComponentsOutOfPages, 'livewire-teams');

    expect($project->exists('resources/views/components/teams/⚡delete-team-modal.blade.php'))->toBeTrue()
        ->and($project->exists('resources/views/pages/teams/⚡index.blade.php'))->toBeTrue()
        ->and($project->exists('resources/views/pages/teams/⚡edit.blade.php'))->toBeTrue()
        ->and($project->get('resources/views/dashboard.blade.php'))
        ->toContain('<livewire:teams.pending-invitations-modal />');
});

it('leaves no namespaced reference behind in any single-file kit', function (string $kit): void {
    [$project] = runTask(new MoveComponentsOutOfPages, $kit);

    foreach ($project->blades() as $path) {
        expect($project->get($path))->not->toContain('pages::');
    }
})->with(['livewire', 'livewire-teams', 'livewire-workos', 'livewire-workos-teams']);

it('is not offered to the class-component kit', function (): void {
    expect((new MoveComponentsOutOfPages)->appliesTo(detectFixture('livewire-class-components')))->toBeFalse();
});

it('has nothing left to move once the components have gone', function (): void {
    [$project] = runTask(new MoveComponentsOutOfPages, 'livewire');

    expect((new MoveComponentsOutOfPages)->appliesTo($project))->toBeFalse();
});

it('groups components by domain and repoints every reference', function (): void {
    [$project] = runTask(new NamespaceComponents, 'livewire');

    expect($project->exists('resources/views/components/brand/logo.blade.php'))->toBeTrue()
        ->and($project->exists('resources/views/components/auth/header.blade.php'))->toBeTrue()
        ->and($project->get('resources/views/layouts/app/sidebar.blade.php'))
        ->toContain('<x-brand.logo')
        ->not->toContain('<x-app-logo');
});

it('drops the prefix the folder now carries', function (): void {
    [$project] = runTask(new NamespaceComponents, 'livewire');

    expect($project->get('resources/views/pages/auth/login.blade.php'))
        ->toContain('<x-auth.session-status')
        ->not->toContain('<x-auth-session-status');
});

it('leaves a component with nothing to group with in the fallback folder', function (): void {
    [$project] = runTask(new NamespaceComponents, 'livewire');

    expect($project->exists('resources/views/components/misc/placeholder-pattern.blade.php'))->toBeTrue()
        ->and($project->get('resources/views/dashboard.blade.php'))
        ->toContain('<x-misc.placeholder-pattern');
});

it('does not confuse two components sharing a name prefix', function (): void {
    [$project] = runTask(new NamespaceComponents, 'livewire');

    $logo = $project->get('resources/views/components/brand/logo.blade.php');

    expect($logo)->toContain('<x-brand.logo-icon')
        ->and($project->exists('resources/views/components/brand/logo-icon.blade.php'))->toBeTrue();
});

it('leaves no loose component behind in any kit', function (string $kit): void {
    [$project] = runTask(new NamespaceComponents, $kit);

    expect($project->looseComponents())->toBe([]);
})->with(starterKits());

it('keeps only the layouts the application renders', function (string $kit): void {
    [$project] = runTask(new KeepOneLayout, $kit);

    expect($project->exists('resources/views/layouts/auth/simple.blade.php'))->toBeTrue()
        ->and($project->exists('resources/views/layouts/auth/card.blade.php'))->toBeFalse()
        ->and($project->exists('resources/views/layouts/auth/split.blade.php'))->toBeFalse()
        ->and($project->exists('resources/views/layouts/app/sidebar.blade.php'))->toBeTrue()
        ->and($project->exists('resources/views/layouts/app/header.blade.php'))->toBeFalse();
})->with(starterKits());

it('follows the delegating layout to the other shell', function (): void {
    $root = copyFixture('livewire');
    $delegate = 'resources/views/layouts/app.blade.php';

    file_put_contents($root.'/'.$delegate, str_replace(
        'app.sidebar',
        'app.header',
        (string) file_get_contents($root.'/'.$delegate),
    ));

    $project = (new ProjectDetector)->detect($root);
    $plan = new Plan;
    $report = new Report;

    (new KeepOneLayout)->contribute($plan, $project, $report);
    (new Applier)->apply($plan, $project, $report);

    expect($project->exists('resources/views/layouts/app/header.blade.php'))->toBeTrue()
        ->and($project->exists('resources/views/layouts/app/sidebar.blade.php'))->toBeFalse();
});

it('touches only the families it was given', function (): void {
    [$project] = runTask(new KeepOneLayout(['auth']), 'livewire');

    expect($project->exists('resources/views/layouts/auth/card.blade.php'))->toBeFalse()
        ->and($project->exists('resources/views/layouts/app/header.blade.php'))->toBeTrue();
});

it('has nothing to delete once one layout is left in each family', function (): void {
    [$project] = runTask(new KeepOneLayout, 'livewire');

    expect((new KeepOneLayout)->appliesTo($project))->toBeFalse();
});

/**
 * Plan every given task against one copy of a fixture, then apply them together.
 *
 * @param  list<Task>  $tasks
 * @return array{Project, Report}
 */
function runTasks(array $tasks, string $kit): array
{
    $project = (new ProjectDetector)->detect(copyFixture($kit));
    $plan = new Plan;
    $report = new Report;

    foreach ($tasks as $task) {
        $task->contribute($plan, $project, $report);
    }

    (new Applier)->apply($plan, $project, $report);

    return [$project, $report];
}

it('empties the layout folders', function (string $kit): void {
    [$project, $report] = runTasks([new FlattenLayouts], $kit);

    expect($project->exists('resources/views/layouts/app'))->toBeFalse()
        ->and($project->exists('resources/views/layouts/auth'))->toBeFalse()
        ->and($project->exists('resources/views/layouts/app-header.blade.php'))->toBeTrue()
        ->and($project->exists('resources/views/layouts/auth-card.blade.php'))->toBeTrue()
        ->and($project->exists('resources/views/layouts/auth-split.blade.php'))->toBeTrue()
        ->and($report->warnings())->toBe([]);
})->with(starterKits());

it('folds the rendered variant into the layout that renders it', function (string $kit): void {
    [$project] = runTasks([new FlattenLayouts], $kit);

    $app = $project->get('resources/views/layouts/app.blade.php');
    $auth = $project->get('resources/views/layouts/auth.blade.php');

    expect($project->exists('resources/views/layouts/app-sidebar.blade.php'))->toBeFalse()
        ->and($project->exists('resources/views/layouts/auth-simple.blade.php'))->toBeFalse()
        ->and($app)->toStartWith('<!DOCTYPE html>')
        ->toContain('<flux:sidebar ')
        ->toContain("        <flux:main>\n            {{ \$slot }}\n        </flux:main>\n")
        ->not->toContain('x-layouts::')
        ->and($auth)->toContain("<div class=\"flex flex-col gap-6\">\n                    {{ \$slot }}\n")
        ->not->toContain('x-layouts::');
})->with(starterKits());

it('deletes the variants the kit does not render rather than flattening them', function (string $kit): void {
    // Both tasks pick their own moment: the deletions land in the move stage, and
    // the flattening reads the folder in reconcile, once they have.
    [$project, $report] = runTasks([new FlattenLayouts, new KeepOneLayout], $kit);

    expect($project->exists('resources/views/layouts/app-header.blade.php'))->toBeFalse()
        ->and($project->exists('resources/views/layouts/auth-card.blade.php'))->toBeFalse()
        ->and($project->exists('resources/views/layouts/auth-split.blade.php'))->toBeFalse()
        ->and($project->exists('resources/views/layouts/app'))->toBeFalse()
        ->and($project->exists('resources/views/layouts/auth'))->toBeFalse()
        ->and($project->get('resources/views/layouts/app.blade.php'))->toContain('<flux:sidebar ')
        ->and($report->warnings())->toBe([]);
})->with(starterKits());

it('folds the header shell when that is the one rendered', function (): void {
    $root = copyFixture('livewire');
    $delegate = 'resources/views/layouts/app.blade.php';

    file_put_contents($root.'/'.$delegate, str_replace(
        'app.sidebar',
        'app.header',
        (string) file_get_contents($root.'/'.$delegate),
    ));

    $project = (new ProjectDetector)->detect($root);
    $plan = new Plan;
    $report = new Report;

    (new FlattenLayouts)->contribute($plan, $project, $report);
    (new Applier)->apply($plan, $project, $report);

    expect($project->get($delegate))->toContain('<flux:header ')
        ->and($project->exists('resources/views/layouts/app-sidebar.blade.php'))->toBeTrue()
        ->and($project->exists('resources/views/layouts/app-header.blade.php'))->toBeFalse();
});

it('repoints whatever rendered a variant that left the folder', function (): void {
    $root = copyFixture('livewire');
    $page = 'resources/views/welcome-back.blade.php';

    file_put_contents(
        $root.'/'.$page,
        "<x-layouts::auth.card>\n    Hello\n</x-layouts::auth.card>\n",
    );

    $project = (new ProjectDetector)->detect($root);
    $plan = new Plan;
    $report = new Report;

    (new FlattenLayouts(['auth']))->contribute($plan, $project, $report);
    (new Applier)->apply($plan, $project, $report);

    expect($project->get($page))->toContain('<x-layouts::auth-card>')
        ->toContain('</x-layouts::auth-card>')
        ->and($report->warnings())->toBe([]);
});

it('flattens a variant it cannot fold instead, and keeps the layout rendering it', function (): void {
    $root = copyFixture('livewire');
    $delegate = 'resources/views/layouts/auth.blade.php';

    file_put_contents($root.'/'.$delegate, str_replace(
        ':title="$title ?? null"',
        ':title="$title ?? null" class="dark"',
        (string) file_get_contents($root.'/'.$delegate),
    ));

    $project = (new ProjectDetector)->detect($root);
    $plan = new Plan;
    $report = new Report;

    (new FlattenLayouts(['auth']))->contribute($plan, $project, $report);
    (new Applier)->apply($plan, $project, $report);

    expect($project->exists('resources/views/layouts/auth'))->toBeFalse()
        ->and($project->exists('resources/views/layouts/auth-simple.blade.php'))->toBeTrue()
        ->and($project->get($delegate))->toContain('<x-layouts::auth-simple')
        ->and($report->warnings())->toContain(
            'Did not fold resources/views/layouts/auth/simple.blade.php into resources/views/layouts/auth.blade.php — '
            .'resources/views/layouts/auth.blade.php passes it attributes other than its own variables. '
            .'It was flattened instead, and resources/views/layouts/auth.blade.php still renders it.',
        );
});

it('does not fold a variant another view renders itself', function (): void {
    $root = copyFixture('livewire');

    file_put_contents(
        $root.'/resources/views/welcome-back.blade.php',
        "<x-layouts::auth.simple>\n    Hello\n</x-layouts::auth.simple>\n",
    );

    $project = (new ProjectDetector)->detect($root);
    $plan = new Plan;
    $report = new Report;

    (new FlattenLayouts(['auth']))->contribute($plan, $project, $report);
    (new Applier)->apply($plan, $project, $report);

    // Folding deletes the file, which would leave that view rendering nothing.
    expect($project->exists('resources/views/layouts/auth-simple.blade.php'))->toBeTrue()
        ->and($project->get('resources/views/welcome-back.blade.php'))->toContain('<x-layouts::auth-simple>')
        ->and($project->get('resources/views/layouts/auth.blade.php'))->toContain('<x-layouts::auth-simple')
        ->and($report->warnings())->toHaveCount(1);
});

it('has nothing left to flatten once the folders are gone', function (): void {
    [$project] = runTasks([new FlattenLayouts], 'livewire');

    expect((new FlattenLayouts)->appliesTo($project))->toBeFalse();
});

it('puts every toast group in the top right when nothing was answered', function (string $kit): void {
    [$project] = runTask(new PositionToasts, $kit);

    $layouts = array_values(array_filter(
        $project->blades(),
        fn (string $path): bool => str_contains($project->get($path), '<flux:toast.group'),
    ));

    expect($layouts)->not->toBeEmpty();

    foreach ($layouts as $path) {
        expect($project->get($path))->toContain('<flux:toast.group position="top end">');
    }
})->with(starterKits());

it('offers every corner but the one the project already has', function (): void {
    $questions = (new PositionToasts)->questions(detectFixture('livewire')->targeting(new FluxLibrary));

    expect($questions)->toHaveCount(1)
        ->and($questions[0]->key)->toBe('corner')
        ->and(array_keys($questions[0]->options))->toBe([
            'top-right',
            'top-center',
            'top-left',
            'bottom-center',
            'bottom-left',
        ])
        ->and($questions[0]->default())->toBe('top-right');
});

it('offers a project leaving Flux only the corners its target can reach', function (): void {
    // Sheaf's toast reads four literal corners and falls back to its own default
    // for anything else, so the two midpoints are not answers on a Sheaf run.
    $questions = (new PositionToasts)->questions(detectFixture('livewire')->targeting(new SheafLibrary));

    expect(array_keys($questions[0]->options))->toBe(['top-right', 'top-left', 'bottom-left'])
        ->and($questions[0]->default())->toBe('top-right');
});

it('spells the answered corner the way Flux reads it', function (string $corner, string $position): void {
    [$project] = runTask((new PositionToasts)->answered(new Answers(['corner' => $corner])), 'livewire');

    $layouts = array_values(array_filter(
        $project->blades(),
        fn (string $path): bool => str_contains($project->get($path), '<flux:toast.group'),
    ));

    expect($layouts)->not->toBeEmpty();

    foreach ($layouts as $path) {
        expect($project->get($path))->toContain(sprintf('<flux:toast.group position="%s">', $position));
    }
})->with([
    ['top-center', 'top center'],
    ['top-left', 'top start'],
    ['bottom-center', 'bottom center'],
    ['bottom-left', 'bottom start'],
]);

it('spells the answered corner the way Sheaf reads it, on the tag Sheaf uses', function (): void {
    $root = sheafKit('livewire');

    $this->artisan('refit', [
        '--force' => true,
        '--answers' => json_encode([
            'library' => 'sheaf',
            'icons' => 'heroicons',
            'tasks' => ['position-toasts'],
            'position-toasts' => ['corner' => 'top-left'],
        ]),
    ])->assertSuccessful();

    $project = (new ProjectDetector)->detect($root);

    $containers = array_values(array_filter(
        $project->blades(),
        fn (string $path): bool => str_contains($project->get($path), '<x-ui.toast'),
    ));

    expect($containers)->not->toBeEmpty();

    foreach ($containers as $path) {
        expect($project->get($path))->toContain('<x-ui.toast position="top-left"');
    }
});

it('has nothing left to do once the toasts have a position', function (): void {
    [$project] = runTask(new PositionToasts, 'livewire');

    expect((new PositionToasts)->appliesTo($project->targeting(new FluxLibrary)))->toBeFalse();
});

it('is offered whichever library the project is heading for', function (): void {
    $offered = fn (object $library): array => array_map(
        fn (Task $task): string => $task->key(),
        app(Refit::class)->tasksFor(detectFixture('livewire')->targeting($library)),
    );

    expect($offered(new FluxLibrary))->toContain('position-toasts')
        ->and($offered(new SheafLibrary))->toContain('position-toasts');
});

it('keeps a toast group that already chose a position', function (): void {
    $root = copyFixture('livewire');
    $layout = 'resources/views/layouts/app/sidebar.blade.php';

    file_put_contents($root.'/'.$layout, str_replace(
        '<flux:toast.group>',
        '<flux:toast.group position="bottom center">',
        (string) file_get_contents($root.'/'.$layout),
    ));

    $project = (new ProjectDetector)->detect($root);
    $plan = new Plan;
    $report = new Report;

    (new PositionToasts)->contribute($plan, $project, $report);
    (new Applier)->apply($plan, $project, $report);

    expect($project->get($layout))
        ->toContain('<flux:toast.group position="bottom center">')
        ->not->toContain('top end');
});

/**
 * Run the button task against a throwaway kit, with the library and the icon
 * set already settled — which is the state it is contributed in.
 *
 * @return array{Project, Report}
 */
function runButtonIcons(string $kit, Library $target, IconStrategy $icons): array
{
    $project = (new ProjectDetector)->detect(copyFixture($kit))->targeting($target)->withIcons($icons);
    $plan = new Plan;
    $report = new Report;

    (new IconButtons)->contribute($plan, $project, $report);

    (new Applier)->apply($plan, $project, $report);

    return [$project, $report];
}

/**
 * The views holding a given string, as project-relative paths.
 *
 * @return list<string>
 */
function viewsWith(Project $project, string $needle): array
{
    return array_values(array_filter(
        $project->blades(),
        fn (string $path): bool => str_contains($project->get($path), $needle),
    ));
}

it('gives the buttons the kit left bare the icon their label asks for', function (string $kit): void {
    [$project] = runButtonIcons($kit, new FluxLibrary, IconStrategy::Keep);

    // The save button is written the same way in all five variations, and the
    // account deletion is the one every kit puts behind a danger button.
    expect(viewsWith($project, '<flux:button icon="check" variant="primary" type="submit"'))->not->toBeEmpty()
        ->and(viewsWith($project, '<flux:button icon="trash" variant="danger"'))->not->toBeEmpty();
})->with(starterKits());

it('reads a label the kit wrote on a line of its own', function (): void {
    [$project] = runButtonIcons('livewire', new FluxLibrary, IconStrategy::Keep);

    expect($project->get('resources/views/pages/auth/reset-password.blade.php'))
        ->toContain('<flux:button icon="key" type="submit" variant="primary"')
        ->and($project->get('resources/views/pages/auth/verify-email.blade.php'))
        ->toContain('icon="envelope"')
        ->toContain('icon="arrow-right-start-on-rectangle"');
});

it('leaves the buttons the kit had already chosen an icon for alone', function (): void {
    [$project] = runButtonIcons('livewire-teams', new FluxLibrary, IconStrategy::Keep);
    $edit = $project->get('resources/views/pages/teams/⚡edit.blade.php');

    expect($edit)->toContain('<flux:button variant="primary" icon="user-plus" data-test="invite-member-button">')
        ->and(substr_count($edit, 'icon="user-plus"'))->toBe(1);
});

it('says which labels it had no icon for', function (): void {
    // "Keep invitation" is the button for declining to cancel an invitation, and
    // there is no icon for that which is not the one for cancelling it.
    [, $report] = runButtonIcons('livewire-teams', new FluxLibrary, IconStrategy::Keep);

    expect($report->notes())->toHaveCount(1)
        ->and($report->notes()[0])->toContain('"Keep invitation"');
});

it('spells the icons in the set the run is heading for', function (): void {
    [$project] = runButtonIcons('livewire', new FluxLibrary, IconStrategy::Lucide);

    expect($project->get('resources/views/pages/auth/reset-password.blade.php'))
        ->toContain('<flux:button icon="key-round" type="submit" variant="primary"')
        ->and(viewsWith($project, 'icon="x"'))->not->toBeEmpty();
});

it('brings the artwork for the Lucide icons the buttons are the first to name', function (): void {
    // The kit has no `x-mark` anywhere, so the icon pass never generates Lucide's
    // `x` — and a name with no override behind it is drawn by Flux's own
    // Heroicons. The task that names it brings its drawing. `key` the kit does
    // have, so that override is the icon pass's to write.
    $project = detectFixture('livewire')->targeting(new FluxLibrary)->withIcons(IconStrategy::Lucide);
    $plan = new Plan;
    $report = new Report;

    (new FluxLibrary)->planIcons($plan, $project, IconStrategy::Lucide, $report);
    (new IconButtons)->contribute($plan, $project, $report);

    $lines = $plan->describe();

    expect($lines)->toContain('  write  resources/views/flux/icon/x.blade.php (Lucide "x", for a button icon)')
        ->and(array_filter($lines, fn (string $line): bool => str_contains($line, 'flux/icon/key-round.blade.php')))
        ->toHaveCount(1);
});

it('brings no artwork where the icon set needs none', function (): void {
    $project = detectFixture('livewire')->targeting(new FluxLibrary)->withIcons(IconStrategy::Heroicons);
    $plan = new Plan;

    (new IconButtons)->contribute($plan, $project, new Report);

    expect(array_keys($plan->grouped()))->toBe(['Reconcile']);
});

it('writes the icons on the tag the project ends on, in that library\'s set', function (): void {
    $root = sheafKit('livewire');

    $this->artisan('refit', [
        '--force' => true,
        '--answers' => json_encode([
            'library' => 'sheaf',
            'icons' => 'phosphor',
            'tasks' => ['icon-buttons'],
        ]),
    ])->assertSuccessful();

    $project = (new ProjectDetector)->detect($root);

    expect(viewsWith($project, '<x-ui.button icon="ps:check"'))->not->toBeEmpty();
});

it('has nothing left to do once the buttons have icons', function (): void {
    [$project] = runButtonIcons('livewire', new FluxLibrary, IconStrategy::Keep);

    expect((new IconButtons)->appliesTo($project))->toBeFalse();
});

it('takes a table of its own, spelled however the caller spells it', function (): void {
    $project = (new ProjectDetector)->detect(copyFixture('livewire'));
    $plan = new Plan;
    $report = new Report;

    (new IconButtons(['Delete Account' => 'x-circle']))->contribute($plan, $project, $report);

    (new Applier)->apply($plan, $project, $report);

    // The table it was given, and nothing of refit's: the saves stay bare.
    expect(viewsWith($project, '<flux:button icon="x-circle" variant="danger"'))->not->toBeEmpty()
        ->and(viewsWith($project, 'icon="check"'))->toBeEmpty();
});

/**
 * Run the settings task against a throwaway kit, with the library and the icon
 * set already settled — which is the state it is contributed in.
 *
 * @return array{Project, Report}
 */
function runSettingsIcons(string $kit, Library $target, IconStrategy $icons): array
{
    $project = (new ProjectDetector)->detect(copyFixture($kit))->targeting($target)->withIcons($icons);
    $plan = new Plan;
    $report = new Report;

    (new IconSettings)->contribute($plan, $project, $report);

    (new Applier)->apply($plan, $project, $report);

    return [$project, $report];
}

/**
 * The settings layout, wherever the kit keeps it.
 */
function settingsLayout(Project $project): string
{
    foreach ($project->blades() as $path) {
        if (str_ends_with($path, 'settings/layout.blade.php')) {
            return $project->get($path);
        }
    }

    return '';
}

it('puts an icon on every row of the settings menu', function (string $kit): void {
    [$project] = runSettingsIcons($kit, new FluxLibrary, IconStrategy::Keep);

    expect(settingsLayout($project))
        ->toContain('<flux:navlist.item icon="user" :href="route(\'profile.edit\')"')
        ->toContain('<flux:navlist.item icon="swatch" :href="route(\'appearance.edit\')"');
})->with(starterKits());

it('puts the team and security rows behind their own icons where the kit has them', function (): void {
    [$project] = runSettingsIcons('livewire-teams', new FluxLibrary, IconStrategy::Keep);

    expect(settingsLayout($project))
        ->toContain('<flux:navlist.item icon="shield-check" :href="route(\'security.edit\')"')
        ->toContain('<flux:navlist.item icon="users" :href="route(\'teams.index\')"');
});

it('opens the settings layout\'s heading to an icon the page names', function (): void {
    [$project] = runSettingsIcons('livewire', new FluxLibrary, IconStrategy::Keep);

    expect(settingsLayout($project))
        ->toContain('<flux:heading class="flex items-center gap-2">')
        ->toContain('@isset($icon)')
        ->toContain('<flux:icon :name="$icon" class="size-4" />')
        ->toContain('@endisset')
        // And the subheading is still the heading's next sibling, which is what
        // Flux draws the gap between the two off.
        ->toContain('</flux:heading>'."\n".'        <flux:subheading>');
});

it('names the icon at every page that calls the layout', function (string $kit): void {
    [$project] = runSettingsIcons($kit, new FluxLibrary, IconStrategy::Keep);

    // The password form's own heading, rather than the word on its menu row.
    expect(viewsWith($project, 'settings.layout icon="key" :heading="__(\'Update password\')"'))->not->toBeEmpty()
        ->and(viewsWith($project, 'settings.layout icon="user" :heading="__(\'Profile\')"'))->not->toBeEmpty();
})->with(['livewire', 'livewire-class-components', 'livewire-teams']);

it('puts an icon on the sections further down the security page', function (string $kit): void {
    [$project] = runSettingsIcons($kit, new FluxLibrary, IconStrategy::Keep);

    expect(viewsWith($project, '<flux:icon name="lock-closed" class="size-4" />'))->not->toBeEmpty()
        ->and(viewsWith($project, '<flux:icon name="finger-print" class="size-4" />'))->not->toBeEmpty()
        // Inside the heading, so the subheading under each section keeps its gap.
        ->and(viewsWith($project, '</flux:heading>'."\n".'                <flux:subheading>'))->not->toBeEmpty();
})->with(['livewire', 'livewire-class-components', 'livewire-teams']);

it('leaves the headings a settings page writes outside the layout alone', function (): void {
    [$project] = runSettingsIcons('livewire-teams', new FluxLibrary, IconStrategy::Keep);

    // The screen-reader heading above the slot says the same word as the menu
    // row, and the modal titles below it say the same words as the sections.
    expect(viewsWith($project, '<flux:heading level="2" class="sr-only">{{ __(\'Teams\') }}</flux:heading>'))->not->toBeEmpty()
        ->and(viewsWith($project, '<flux:heading size="lg">{{ __(\'Remove passkey\') }}</flux:heading>'))->not->toBeEmpty();
});

it('leaves a row that already chose an icon alone', function (): void {
    $root = copyFixture('livewire');
    $layout = $root.'/resources/views/pages/settings/layout.blade.php';

    file_put_contents($layout, str_replace(
        '<flux:navlist.item :href="route(\'profile.edit\')"',
        '<flux:navlist.item icon="identification" :href="route(\'profile.edit\')"',
        (string) file_get_contents($layout),
    ));

    $project = (new ProjectDetector)->detect($root)->targeting(new FluxLibrary)->withIcons(IconStrategy::Keep);
    $plan = new Plan;
    $report = new Report;

    (new IconSettings)->contribute($plan, $project, $report);
    (new Applier)->apply($plan, $project, $report);

    expect($project->get('resources/views/pages/settings/layout.blade.php'))
        ->toContain('icon="identification"')
        ->not->toContain('icon="user"');
});

it('says which settings sections it had no icon for', function (): void {
    $root = copyFixture('livewire');
    $layout = $root.'/resources/views/pages/settings/layout.blade.php';

    file_put_contents($layout, str_replace(
        '</flux:navlist>',
        '    <flux:navlist.item :href="route(\'billing.edit\')" wire:navigate>{{ __(\'Billing\') }}</flux:navlist.item>'."\n        </flux:navlist>",
        (string) file_get_contents($layout),
    ));

    $project = (new ProjectDetector)->detect($root)->targeting(new FluxLibrary)->withIcons(IconStrategy::Keep);
    $plan = new Plan;
    $report = new Report;

    (new IconSettings)->contribute($plan, $project, $report);
    (new Applier)->apply($plan, $project, $report);

    expect($report->notes())->toHaveCount(1)
        ->and($report->notes()[0])->toContain('"Billing"');
});

it('spells the settings icons in the set the run is heading for', function (): void {
    [$project] = runSettingsIcons('livewire', new FluxLibrary, IconStrategy::Lucide);

    expect(settingsLayout($project))
        ->toContain('icon="swatch-book"')
        ->toContain('icon="user"')
        ->and(viewsWith($project, 'icon="key-round"'))->not->toBeEmpty();
});

it('brings the artwork for the Lucide icons the settings sections are the first to name', function (): void {
    // `users` the kit already draws, so that override is the icon pass's to
    // write; the person, the shield and the swatches are refit's.
    $project = detectFixture('livewire-teams')->targeting(new FluxLibrary)->withIcons(IconStrategy::Lucide);
    $plan = new Plan;
    $report = new Report;

    (new FluxLibrary)->planIcons($plan, $project, IconStrategy::Lucide, $report);
    (new IconSettings)->contribute($plan, $project, $report);

    $lines = $plan->describe();

    expect($lines)->toContain('  write  resources/views/flux/icon/shield-check.blade.php (Lucide "shield-check", for a settings icon)')
        ->toContain('  write  resources/views/flux/icon/swatch-book.blade.php (Lucide "swatch-book", for a settings icon)')
        ->and(array_filter($lines, fn (string $line): bool => str_contains($line, 'flux/icon/users.blade.php')))
        ->toHaveCount(1)
        // The padlock and the fingerprint the security page's own sections want
        // are names the kit already draws, so those two stay the icon pass's.
        ->and(array_filter($lines, fn (string $line): bool => str_contains($line, 'flux/icon/lock.blade.php')))
        ->toHaveCount(1)
        ->and(array_filter($lines, fn (string $line): bool => str_contains($line, 'flux/icon/fingerprint-pattern.blade.php')))
        ->toHaveCount(1);
});

it('writes the settings icons on the components the project ends on', function (): void {
    $root = sheafKit('livewire-teams');

    $this->artisan('refit', [
        '--force' => true,
        '--answers' => json_encode([
            'library' => 'sheaf',
            'icons' => 'phosphor',
            'tasks' => ['icon-settings'],
        ]),
    ])->assertSuccessful();

    $project = (new ProjectDetector)->detect($root);

    // Sheaf moves a nav row's label into an attribute, so the sweep reads it
    // from there and the icon still lands.
    expect(settingsLayout($project))
        ->toContain('<x-ui.navlist.item icon="ps:user"')
        ->toContain('<x-ui.navlist.item icon="ps:users"')
        ->toContain('<x-ui.icon :name="$icon"')
        ->and(viewsWith($project, 'settings.layout icon="ps:key"'))->not->toBeEmpty();
});

it('lands on the settings layout wherever the rest of the run has moved it', function (): void {
    $root = useKit('livewire-teams');

    $this->artisan('refit', [
        '--force' => true,
        '--answers' => json_encode([
            'library' => 'flux',
            'icons' => 'lucide',
            'tasks' => ['components-out-of-pages', 'icon-settings'],
        ]),
    ])->assertSuccessful();

    $project = (new ProjectDetector)->detect($root);

    // The layout is out of the pages folder and the pages call it by its new
    // name, so the sweep had to find both after the move.
    expect($project->get('resources/views/components/settings/layout.blade.php'))
        ->toContain('<flux:navlist.item icon="swatch-book"')
        ->toContain('<flux:icon :name="$icon"')
        ->and(viewsWith($project, '<x-settings.layout icon="user"'))->not->toBeEmpty()
        // And the artwork for the names refit was the first to write.
        ->and($project->exists('resources/views/flux/icon/user.blade.php'))->toBeTrue()
        ->and($project->exists('resources/views/flux/icon/shield-check.blade.php'))->toBeTrue()
        ->and($project->exists('resources/views/flux/icon/swatch-book.blade.php'))->toBeTrue();
});

it('has nothing left to do once the settings sections have icons', function (): void {
    [$project] = runSettingsIcons('livewire', new FluxLibrary, IconStrategy::Keep);

    expect((new IconSettings)->appliesTo($project))->toBeFalse();
});

it('takes a settings table of its own', function (): void {
    $project = (new ProjectDetector)->detect(copyFixture('livewire'));
    $plan = new Plan;
    $report = new Report;

    (new IconSettings(['Profile' => 'identification']))->contribute($plan, $project, $report);

    (new Applier)->apply($plan, $project, $report);

    // The table it was given, and nothing of refit's: appearance stays bare.
    expect(settingsLayout($project))
        ->toContain('<flux:navlist.item icon="identification" :href="route(\'profile.edit\')"')
        ->not->toContain('icon="swatch"');
});

/**
 * The app layouts of a project, as project-relative paths.
 *
 * @return list<string>
 */
function appLayouts(Project $project): array
{
    return array_values(array_filter(
        $project->blades(),
        fn (string $path): bool => str_starts_with($path, 'resources/views/layouts/app'),
    ));
}

/**
 * Every line of a view that reads the signed-in user with no guard open.
 *
 * Counted rather than parsed, which is enough: the kit writes one directive per
 * line and so does refit.
 *
 * @return list<string>
 */
function unguardedLines(string $source): array
{
    $depth = 0;
    $found = [];

    foreach (explode("\n", $source) as $line) {
        $depth += (int) preg_match_all('/@(?:auth|guest)\b/', $line);

        if ($depth === 0 && (str_contains($line, 'auth()->user(') || str_contains($line, 'Auth::user('))) {
            $found[] = trim($line);
        }

        $depth -= (int) preg_match_all('/@end(?:auth|guest)\b/', $line);
    }

    return $found;
}

it('leaves no app layout reading a user it might not have', function (string $kit): void {
    [$project] = runTask(new OpenLayoutsToGuests, $kit);

    expect(appLayouts($project))->not->toBeEmpty();

    foreach (appLayouts($project) as $path) {
        expect(unguardedLines($project->get($path)))->toBe([]);
    }
})->with(starterKits());

it('guards the user menu the layout renders as a component', function (string $kit): void {
    // Nothing in the layout says the menu needs a user. The component does.
    [$project] = runTask(new OpenLayoutsToGuests, $kit);

    foreach (appLayouts($project) as $path) {
        $source = $project->get($path);

        if (! str_contains($source, '<x-desktop-user-menu')) {
            continue;
        }

        expect($source)->toMatch('/@auth\s+<x-desktop-user-menu/');
    }
})->with(starterKits());

it('offers a guest the way in that the user menu was', function (string $kit): void {
    [$project] = runTask(new OpenLayoutsToGuests, $kit);
    $guarded = 0;

    foreach (appLayouts($project) as $path) {
        $source = $project->get($path);

        // The delegating layout holds no chrome, so it has nothing to guard.
        if (! str_contains($source, '@auth')) {
            continue;
        }

        // What the links wear is GuardSignedInChromeTest's to pin down; here it
        // is only that a guest is given one at all.
        expect($source)
            ->toContain('@else')
            ->toMatch('/<flux:button :href="route\(\'login\'\)"[^>]*>\{\{ __\(\'Log in\'\) \}\}<\/flux:button>/');

        $guarded++;
    }

    expect($guarded)->toBeGreaterThan(0);
})->with(starterKits());

it('offers a guest the way in the kit still has to offer', function (string $kit): void {
    [$project] = runTask(new OpenLayoutsToGuests, $kit);
    $registers = $project->has(Feature::Registration);
    $guarded = 0;

    foreach (appLayouts($project) as $path) {
        $source = $project->get($path);

        if (! str_contains($source, '@else')) {
            continue;
        }

        // The WorkOS kits hand registration to AuthKit, so there is no
        // `register` route for refit to name — and naming one would throw.
        // Two ways in go in a box of their own: `<flux:header>` gives its
        // children no room between them, so a loose pair comes out touching.
        $registers
            ? expect($source)
                ->toMatch('/<flux:button :href="route\(\'register\'\)"[^>]*variant="primary"[^>]*>\{\{ __\(\'Register\'\) \}\}<\/flux:button>/')
                ->toMatch('/<div class="(?:[^"]* )?flex items-center gap-2">\s+<flux:button :href="route\(\'login\'\)"/')
            : expect($source)
                ->not->toContain('route(\'register\')')
                ->not->toContain('<div class="flex items-center gap-2">');

        $guarded++;
    }

    expect($guarded)->toBeGreaterThan(0);
})->with(starterKits());

it('guards the team chrome without offering a guest a stand-in for it', function (string $kit): void {
    [$project] = runTask(new OpenLayoutsToGuests, $kit);

    foreach (appLayouts($project) as $path) {
        $source = $project->get($path);

        if (! str_contains($source, '<livewire:team-switcher')) {
            continue;
        }

        expect($source)->toMatch('/@auth\s+<livewire:team-switcher \/>\s+@endauth/')
            ->toMatch('/@auth\s+<livewire:create-team-modal \/>\s+@endauth/');
    }
})->with(['livewire-teams', 'livewire-workos-teams']);

it('leaves the navigation a guest can still use outside the guard', function (): void {
    [$project] = runTask(new OpenLayoutsToGuests, 'livewire');
    $source = $project->get('resources/views/layouts/app/sidebar.blade.php');

    // The sidebar holds the user menu, so a guard around the sidebar would take
    // the navigation and the brand with it.
    expect($source)->toContain('<flux:sidebar sticky collapsible="mobile"')
        ->toMatch('/<flux:sidebar sticky[^>]*>\s+<flux:sidebar\.header>/')
        ->and(substr_count($source, '@auth'))->toBe(2);
});

it('leaves every view but the app layouts exactly as it found them', function (string $kit): void {
    // The auth layouts render for a guest already, that being their whole job,
    // and every other view holding an auth()->user() is behind a middleware.
    [$project] = runTask(new OpenLayoutsToGuests, $kit);
    $kept = detectFixture($kit);

    foreach ($project->blades() as $path) {
        if (str_starts_with($path, 'resources/views/layouts/app')) {
            continue;
        }

        expect($project->get($path))->toBe($kept->get($path));
    }
})->with(starterKits());

it('guards the shell whatever shape the other layout tasks left it in', function (): void {
    [$project] = runTasks([new KeepOneLayout, new FlattenLayouts, new OpenLayoutsToGuests], 'livewire');

    expect($project->exists('resources/views/layouts/app/sidebar.blade.php'))->toBeFalse()
        ->and(unguardedLines($project->get('resources/views/layouts/app.blade.php')))->toBe([])
        ->and($project->get('resources/views/layouts/app.blade.php'))->toContain('@auth');
});

it('guards the chrome a target wrote from its own stubs, in that target\'s tags', function (): void {
    // Sheaf cannot be reached by renaming Flux's tags, so it writes the app
    // layouts again from its own stubs — and the guard has to land on what it
    // wrote rather than on what the kit shipped.
    $root = sheafKit('livewire');

    $this->artisan('refit', [
        '--force' => true,
        '--answers' => json_encode([
            'library' => 'sheaf',
            'icons' => 'heroicons',
            'tasks' => ['guests-in-app-layouts'],
        ]),
    ])->assertSuccessful();

    $sidebar = (new ProjectDetector)->detect($root)->get('resources/views/layouts/app/sidebar.blade.php');

    expect(unguardedLines($sidebar))->toBe([])
        ->and($sidebar)->toContain('<x-ui.button :href="route(\'login\')" variant="ghost" class="flex-1">{{ __(\'Log in\') }}</x-ui.button>')
        ->and($sidebar)->toContain('<x-ui.button :href="route(\'register\')" variant="primary" class="flex-1">{{ __(\'Register\') }}</x-ui.button>')
        ->and($sidebar)->toContain('items-center gap-2">')
        ->not->toContain('<flux:button');
});

it('has nothing left to guard once the shell renders for a guest', function (): void {
    [$project] = runTask(new OpenLayoutsToGuests, 'livewire');

    expect((new OpenLayoutsToGuests)->appliesTo($project))->toBeFalse();
});

/**
 * Open the layouts of a project that has already answered the library and the
 * icon question, which is the project the command hands a task.
 */
function runGuests(
    string $kit,
    Library $target,
    IconStrategy $icons,
    string $show = 'text',
    ?OverrideGenerator $generator = null,
): Project {
    $project = (new ProjectDetector)->detect(copyFixture($kit))->targeting($target)->withIcons($icons);
    $plan = new Plan;
    $report = new Report;
    $task = new OpenLayoutsToGuests('app', 'text', $generator ?? new OverrideGenerator);

    $task->answered(new Answers(['show' => $show]))->contribute($plan, $project, $report);

    (new Applier)->apply($plan, $project, $report);

    return $project;
}

/**
 * An artwork bundle with nothing in it, standing in for an icon refit cannot
 * draw — which is the one thing that leaves a run with no icon to offer.
 */
function emptyBundle(): OverrideGenerator
{
    return new OverrideGenerator(iconDirectory: sys_get_temp_dir().'/refit-no-icons');
}

/**
 * The ways in one guarded layout holds, as whole tags.
 *
 * @return list<string>
 */
function waysIn(Project $project, string $path = 'resources/views/layouts/app/sidebar.blade.php'): array
{
    preg_match_all('/<[a-z:.\-]*button [^>]*>/', $project->get($path), $matches);

    return $matches[0];
}

it('asks whether the way in is words or a drawing, and nothing else', function (): void {
    // Whether the words get an icon beside them is every button's question
    // rather than these two's, so it is the button sweep that answers it.
    $questions = (new OpenLayoutsToGuests)->questions(
        detectFixture('livewire')->targeting(new FluxLibrary)->withIcons(IconStrategy::Keep),
    );

    expect($questions)->toHaveCount(1)
        ->and($questions[0]->key)->toBe('show')
        ->and($questions[0]->label)->toBe('What should the log in and register buttons a guest gets show?')
        ->and(array_keys($questions[0]->options))->toBe(['text', 'icon'])
        ->and($questions[0]->default())->toBe('text');
});

it('names the buttons the prompt is about, and only the ones the kit has', function (): void {
    // The prompt names the buttons rather than the task asking about them, and
    // the WorkOS kits hand registration to AuthKit — so there is one to name.
    $questions = (new OpenLayoutsToGuests)->questions(
        detectFixture('livewire-workos')->targeting(new FluxLibrary)->withIcons(IconStrategy::Keep),
    );

    expect($questions[0]->label)->toBe('What should the log in button a guest gets show?');
});

it('asks nothing where it has no icon it could draw', function (): void {
    // The one thing that leaves a run with nothing to offer: a Lucide name refit
    // bundles no artwork for. Flux would resolve it against its own Heroicons
    // and leave one icon from the set the project is leaving in the new one.
    $questions = (new OpenLayoutsToGuests('app', 'text', emptyBundle()))->questions(
        detectFixture('livewire')->targeting(new FluxLibrary)->withIcons(IconStrategy::Lucide),
    );

    expect($questions)->toBe([]);
});

it('leaves the way in made of words where it has no icon it could draw', function (): void {
    $project = runGuests('livewire', new FluxLibrary, IconStrategy::Lucide, 'icon', emptyBundle());

    expect(waysIn($project))->not->toBeEmpty()
        ->each(fn ($tag) => $tag->not->toContain('icon='));
});

it('brings the artwork for the Lucide icon only it names', function (): void {
    // `log-in` is in the kit nowhere, so the icon pass never generates an
    // override for it — and a name with no override behind it is drawn by Flux's
    // own Heroicons. The task that names it brings its drawing.
    $project = runGuests('livewire', new FluxLibrary, IconStrategy::Lucide, 'icon');

    expect($project->get('resources/views/layouts/app/sidebar.blade.php'))
        ->toContain('<flux:button :href="route(\'login\')" icon="log-in" :aria-label="__(\'Log in\')" variant="subtle" class="flex-1" />')
        ->toContain('<flux:button :href="route(\'register\')" icon="user-plus" :aria-label="__(\'Register\')" variant="primary" class="flex-1" />')
        ->and($project->get('resources/views/flux/icon/log-in.blade.php'))
        ->toContain('Credit: Lucide')
        ->and($project->exists('resources/views/flux/icon/user-plus.blade.php'))->toBeTrue();
});

it('leaves an override the icon pass is already writing to the icon pass', function (): void {
    // `user-plus` is in the teams kits, so the Lucide pass generates its override
    // already. The same file planned twice is a preview line promising work
    // nobody needs.
    $project = detectFixture('livewire-teams')->targeting(new FluxLibrary)->withIcons(IconStrategy::Lucide);
    $plan = new Plan;
    $report = new Report;

    (new FluxLibrary)->planIcons($plan, $project, IconStrategy::Lucide, $report);
    (new OpenLayoutsToGuests('app', 'icon'))->contribute($plan, $project, $report);

    $lines = $plan->describe();

    expect(array_filter($lines, fn (string $line): bool => str_contains($line, 'flux/icon/user-plus.blade.php')))
        ->toHaveCount(1)
        ->and($lines)
        ->toContain('  write  resources/views/flux/icon/log-in.blade.php (Lucide "log-in", for the way in a guest gets)');
});

it('spells the icon in the set the run is heading for', function (): void {
    // Phosphor is Sheaf's other answer, and Sheaf's icon component reads the set
    // off the name: a bare one is a Heroicon, `ps:` is Phosphor.
    $project = runGuests('livewire', new SheafLibrary, IconStrategy::Phosphor, 'icon');

    expect($project->get('resources/views/layouts/app/sidebar.blade.php'))
        ->toContain('<x-ui.button :href="route(\'login\')" icon="ps:sign-in" :aria-label="__(\'Log in\')" variant="ghost" class="flex-1" />')
        ->toContain('<x-ui.button :href="route(\'register\')" icon="ps:user-plus" :aria-label="__(\'Register\')" variant="primary" class="flex-1" />');
});

it('writes the way in with nothing but words when that is the answer', function (): void {
    // Which is the answer nobody has to give: the icon on it, if it gets one, is
    // the button sweep's to write.
    $project = runGuests('livewire', new FluxLibrary, IconStrategy::Heroicons, 'text');

    expect($project->get('resources/views/layouts/app/sidebar.blade.php'))
        ->toContain('<flux:button :href="route(\'login\')" variant="subtle" class="flex-1">{{ __(\'Log in\') }}</flux:button>')
        ->and(waysIn($project))->each(fn ($tag) => $tag->not->toContain('icon='));
});

it('leaves the icon on a way in made of words to the button sweep', function (): void {
    // The guard writes the way in bare and the sweep reads it the way it reads
    // every other button — which is also what brings the artwork for a Lucide
    // name no file in the tree holds yet.
    $root = useKit('livewire');

    $this->artisan('refit', [
        '--force' => true,
        '--answers' => json_encode([
            'icons' => 'lucide',
            'tasks' => ['guests-in-app-layouts', 'icon-buttons'],
        ]),
    ])->assertSuccessful();

    expect(file_get_contents($root.'/resources/views/layouts/app/sidebar.blade.php'))
        ->toContain('<flux:button icon="log-in" :href="route(\'login\')" variant="subtle" class="flex-1">{{ __(\'Log in\') }}</flux:button>')
        ->toContain('<flux:button icon="user-plus" :href="route(\'register\')" variant="primary" class="flex-1">{{ __(\'Register\') }}</flux:button>')
        ->and(is_file($root.'/resources/views/flux/icon/log-in.blade.php'))->toBeTrue();
});

it('brings no artwork for a way in no sweep is going to put an icon on', function (): void {
    // The guest task alone leaves the words bare, so a drawing for the icon the
    // sweep would have written is a file nothing in the project draws from.
    $project = detectFixture('livewire')->targeting(new FluxLibrary)->withIcons(IconStrategy::Lucide);
    $plan = new Plan;

    (new OpenLayoutsToGuests)->contribute($plan, $project, new Report);

    expect($plan->writes('resources/views/flux/icon/log-in.blade.php'))->toBeFalse();
});

it('leaves an icon on its own saying what it stands for', function (): void {
    // A button with nothing in it reads as its own route to a screen reader, so
    // the label the icon replaced becomes the aria-label.
    $project = runGuests('livewire', new FluxLibrary, IconStrategy::Heroicons, 'icon');

    expect($project->get('resources/views/layouts/app/sidebar.blade.php'))
        ->toContain('<flux:button :href="route(\'login\')" icon="arrow-right-end-on-rectangle" :aria-label="__(\'Log in\')" variant="subtle" class="flex-1" />')
        ->toContain('<flux:button :href="route(\'register\')" icon="user-plus" :aria-label="__(\'Register\')" variant="primary" class="flex-1" />')
        ->not->toContain('{{ __(\'Log in\') }}');
});

it('drops the Flux Pro source line', function (): void {
    [$project] = runTask(new RemoveFluxProSource, 'livewire');

    expect($project->get('resources/css/app.css'))
        ->not->toContain('flux-pro')
        ->toContain("@import 'tailwindcss';");
});

it('does not offer the Flux Pro cleanup when Flux Pro is installed', function (): void {
    $root = copyFixture('livewire');

    file_put_contents($root.'/composer.lock', '{"packages":[{"name":"livewire/flux-pro"}]}');

    $project = (new ProjectDetector)->detect($root)->targeting(new FluxLibrary);

    expect($project->library(FluxLibrary::KEY)?->pro)->toBeTrue()
        ->and((new RemoveFluxProSource)->appliesTo($project))->toBeFalse();
});

it('deletes the non-icon Flux overrides and keeps the icons', function (string $kit): void {
    [$project, $report] = runTask(new RemoveFluxOverrides, $kit);

    expect($project->exists('resources/views/flux/navlist'))->toBeFalse()
        ->and($project->exists('resources/views/flux/icon/layout-grid.blade.php'))->toBeTrue()
        ->and($report->warnings())->toBe([]);
})->with(starterKits());

it('removes the whole Flux override directory once the icons have gone too', function (): void {
    $root = copyFixture('livewire');
    $project = (new ProjectDetector)->detect($root)->targeting(new FluxLibrary);
    $plan = new Plan;
    $report = new Report;

    app(FluxLibrary::class)->planIcons($plan, $project, IconStrategy::Heroicons, $report);
    (new RemoveFluxOverrides)->contribute($plan, $project, $report);
    (new Applier)->apply($plan, $project, $report);

    expect($project->exists('resources/views/flux'))->toBeFalse()
        ->and($report->warnings())->toBe([]);
});

it('does not offer the override cleanup once only icons are left', function (): void {
    [$project] = runTask(new RemoveFluxOverrides, 'livewire');

    expect((new RemoveFluxOverrides)->appliesTo($project->targeting(new FluxLibrary)))->toBeFalse();
});

/**
 * A copied fixture that looks like `composer require --dev spatie/laravel-login-link`
 * has already been run, so a plan over it is the view edit and nothing else.
 *
 * Fixtures are raw checkouts with no vendor directory, and a test that let the
 * install run would be a test of Packagist.
 */
function loginLinkKit(string $kit): string
{
    $root = copyFixture($kit);

    @unlink($root.'/chisel.php');

    $manifest = json_decode((string) file_get_contents($root.'/composer.json'), true);
    $manifest['require-dev'][LoginLinks::PACKAGE] = '^1.6';
    file_put_contents($root.'/composer.json', (string) json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

    app()->setBasePath($root);

    return $root;
}

function loginPage(string $root): string
{
    return (string) file_get_contents($root.'/resources/views/pages/auth/login.blade.php');
}

it('offers developer logins to every kit that has a login form of its own', function (string $kit): void {
    // The WorkOS variations have no login view at all: the kit redirects to
    // AuthKit, and the password never reaches the application.
    expect((new LoginLinks)->appliesTo(detectFixture($kit)))->toBe(! str_contains($kit, 'workos'));
})->with(starterKits());

it('installs the package before it writes a view that points at it', function (): void {
    $plan = new Plan;

    (new LoginLinks(['test', 'admin']))->contribute($plan, detectFixture('livewire'), new Report);

    expect($plan->describe())
        ->toContain('Dependencies')
        ->toContain('  run    composer require spatie/laravel-login-link --dev --no-interaction (Installing spatie/laravel-login-link)')
        ->toContain('  edit   the login view — 2 developer logins under the form, for local only');
});

it('leaves the install out of a project that already has the package', function (): void {
    $root = loginLinkKit('livewire');
    $plan = new Plan;

    (new LoginLinks)->contribute($plan, (new ProjectDetector)->detect($root), new Report);

    expect(implode("\n", $plan->describe()))
        ->not->toContain('composer require')
        ->toContain('1 developer login under the form');
});

it('writes a working link for every account it offers', function (): void {
    $root = loginLinkKit('livewire');
    $project = (new ProjectDetector)->detect($root);
    $plan = new Plan;
    $report = new Report;

    (new LoginLinks(array_keys(LoginLinks::ACCOUNTS)))->contribute($plan, $project, $report);
    (new Applier)->apply($plan, $project, $report);

    expect(loginPage($root))
        ->toContain('<x-login-link email="test@example.com" :user-attributes="[\'name\' => \'Test User\']" label="Test User" />')
        ->toContain('<x-login-link email="admin@example.com" :user-attributes="[\'name\' => \'Admin User\']" label="Admin User" />')
        ->toContain('<x-login-link label="First user" />')
        // The new user is a different one every render, which is the only way to
        // land on an account with nothing behind it twice in a row — down to the
        // name, which is the factory's to invent.
        ->toContain('<x-login-link :email="\'new-\'.Str::random(8).\'@example.com\'" label="New user" />')
        // And the unverified one carries no address at all, so verifying it does
        // not turn the next click into a unique constraint.
        ->toContain('<x-login-link :user-attributes="[\'name\' => \'Unverified User\', \'email_verified_at\' => null]" label="Unverified user" />');
});

it('wraps the logins in Flux\'s own card on a project staying on Flux', function (): void {
    $root = loginLinkKit('livewire');
    $project = (new ProjectDetector)->detect($root)->targeting(new FluxLibrary);
    $plan = new Plan;
    $report = new Report;

    (new LoginLinks)->contribute($plan, $project, $report);
    (new Applier)->apply($plan, $project, $report);

    // `flux:card` is in the free edition, so a kit that has Flux has the card —
    // there is nothing for the plan to install.
    expect(loginPage($root))->toContain('<flux:card variant="outline" class="rounded-lg p-4 text-sm text-center">')
        ->toContain('<flux:heading size="base" class="mb-2">Log in as</flux:heading>')
        ->toContain('</flux:card>')
        ->and(implode("\n", $plan->describe()))->not->toContain('sheaf:install');
});

it('wraps them in Sheaf\'s card on a project heading for Sheaf', function (): void {
    $root = loginLinkKit('livewire');

    // Stand in for the install below, so this test is about the spelling.
    @mkdir($root.'/'.SheafLibrary::COMPONENT_DIRECTORY.'/card', 0755, true);
    touch($root.'/'.SheafLibrary::COMPONENT_DIRECTORY.'/card/index.blade.php');

    $project = (new ProjectDetector)->detect($root)->targeting(new SheafLibrary);
    $plan = new Plan;
    $report = new Report;

    (new LoginLinks)->contribute($plan, $project, $report);
    (new Applier)->apply($plan, $project, $report);

    // Written as Sheaf's rather than left to the migration: that runs in this
    // same pass, and ahead of this, so a flux: tag written here would survive it.
    expect(loginPage($root))->toContain('<x-ui.card class="rounded-lg p-4 text-sm text-center">')
        ->toContain('</x-ui.card>')
        // Including the heading: Sheaf puts the same word one step further up its
        // own scale, so `lg` there is the size Flux calls `xl`.
        ->toContain('<x-ui.heading size="xs" class="mb-2">Log in as</x-ui.heading>')
        // The rest of the view is still full of flux: tags — the migration that
        // renames those is not part of this plan. Only the two refit writes here
        // have to arrive in Sheaf's spelling.
        ->not->toContain('flux:card')
        ->not->toContain('flux:heading');
});

it('brings Sheaf the card the kit never gave it a reason to install', function (): void {
    $plan = new Plan;

    // The fixture has neither the package nor the component, so both installs are
    // planned — and both in the stage that runs before anything is written.
    (new LoginLinks)->contribute($plan, detectFixture('livewire')->targeting(new SheafLibrary), new Report);

    expect($plan->describe())
        ->toContain('  run    php artisan sheaf:install card --no-interaction (Installing Sheaf\'s "card")')
        ->toContain('  run    composer require spatie/laravel-login-link --dev --no-interaction (Installing spatie/laravel-login-link)');

    $stages = array_keys($plan->grouped());

    expect(array_slice($stages, 0, 1))->toBe(['Dependencies']);
});

it('offers an unverified login where something holds a user to their address', function (): void {
    $accounts = fn (string $kit): array => array_keys(
        (new LoginLinks)->questions(detectFixture($kit))[0]->options,
    );

    // The kit's own User model implements MustVerifyEmail and its routes are
    // guarded with `verified`, so an unverified login lands on the verify screen.
    expect($accounts('livewire'))->toContain('unverified')
        // The WorkOS variations ship that import commented out above a class that
        // does not implement it, which is a project the middleware waves through.
        ->and($accounts('livewire-workos'))->not->toContain('unverified')
        ->and($accounts('livewire-workos'))->toContain('test');
});

it('writes the unverified link only where it was asked for', function (): void {
    $root = loginLinkKit('livewire');
    $project = (new ProjectDetector)->detect($root);
    $plan = new Plan;
    $report = new Report;

    (new LoginLinks(['test']))->contribute($plan, $project, $report);
    (new Applier)->apply($plan, $project, $report);

    expect(loginPage($root))->not->toContain('email_verified_at');
});

it('names the accounts it creates, rather than leaving them to the factory', function (): void {
    $root = loginLinkKit('livewire');
    $project = (new ProjectDetector)->detect($root);
    $plan = new Plan;
    $report = new Report;

    (new LoginLinks(['test', 'admin', 'new']))->contribute($plan, $project, $report);
    (new Applier)->apply($plan, $project, $report);

    // The kit's UserFactory fills the name with fake()->name(), so an account
    // the package creates is nameless unless the link says otherwise — and the
    // test user's name is spelled exactly as DatabaseSeeder writes it, because
    // the package looks an account up by every attribute it is given.
    expect($project->get('database/seeders/DatabaseSeeder.php'))->toContain("'name' => 'Test User'")
        ->and(loginPage($root))
        ->toContain("'name' => 'Test User'")
        ->toContain("'name' => 'Admin User'")
        // Not the one standing in for a signup, though: a new user arrives with
        // a name of their own, and the factory's is closer to that than ours.
        ->not->toContain("'name' => 'New User'");
});

it('has nothing left to offer once the login page offers logins', function (): void {
    $root = loginLinkKit('livewire');
    $project = (new ProjectDetector)->detect($root);
    $plan = new Plan;
    $report = new Report;

    (new LoginLinks)->contribute($plan, $project, $report);
    (new Applier)->apply($plan, $project, $report);

    expect((new LoginLinks)->appliesTo($project))->toBeFalse();
});

it('says so rather than installing a package it would use nowhere', function (): void {
    $plan = new Plan;
    $report = new Report;

    (new LoginLinks([]))->contribute($plan, detectFixture('livewire'), $report);

    expect($plan->isEmpty())->toBeTrue()
        ->and(implode("\n", $report->warnings()))->toContain('none of the accounts');
});

it('asks which developer logins to offer, and writes the ones picked', function (): void {
    $root = loginLinkKit('livewire');

    $this->artisan('refit', ['--force' => true])
        ->expectsQuestion('Which component library should this project end up on?', 'flux')
        ->expectsQuestion('Add Flux Pro to this project?', false)
        ->expectsQuestion('The kit ships Heroicons with a few Lucide icons vendored in. What would you like?', 'keep')
        ->expectsQuestion('Which layout should the signed-in pages use?', 'sidebar')
        ->expectsQuestion('Which layout should the login and registration pages use?', 'simple')
        ->expectsQuestion('Which tasks would you like to run?', ['login-links'])
        ->expectsQuestion('Which developer logins should the login page offer?', ['admin', 'new'])
        ->expectsQuestion('Apply these changes?', true)
        ->expectsQuestion('Remove refit from this project now?', false)
        ->assertSuccessful();

    expect(loginPage($root))
        ->toContain('email="admin@example.com"')
        ->toContain('Str::random(8)')
        ->not->toContain('email="test@example.com"');
});

it('reads the accounts out of --answers under the task\'s own key', function (): void {
    $root = loginLinkKit('livewire');

    $this->artisan('refit', [
        '--force' => true,
        '--answers' => json_encode([
            'tasks' => ['login-links'],
            'login-links' => ['accounts' => ['test', 'first']],
        ]),
    ])->assertSuccessful();

    expect(loginPage($root))
        ->toContain('email="test@example.com"')
        ->toContain('<x-login-link label="First user" />')
        ->not->toContain('admin@example.com');
});

it('falls back to the one account the kit seeds when --answers names none it knows', function (): void {
    $root = loginLinkKit('livewire');

    $this->artisan('refit', [
        '--force' => true,
        '--answers' => json_encode([
            'tasks' => ['login-links'],
            'login-links' => ['accounts' => ['nobody']],
        ]),
    ])->assertSuccessful();

    expect(loginPage($root))->toContain('email="test@example.com"');
});

/**
 * Run the dark mode switch over a copied fixture, as a project heading for one
 * library and one icon set.
 *
 * @return array{Project, Plan, Report}
 */
function runSwitch(
    string $kit = 'livewire',
    ?Library $target = null,
    ?IconStrategy $icons = null,
    ?Report $report = null,
    ?OverrideGenerator $generator = null,
    string $settings = DarkModeSwitch::KEEP,
): array {
    $project = (new ProjectDetector)->detect(copyFixture($kit))
        ->targeting($target ?? new FluxLibrary)
        ->withIcons($icons ?? IconStrategy::Keep);

    $plan = new Plan;
    $report ??= new Report;

    (new DarkModeSwitch(generator: $generator ?? new OverrideGenerator))
        ->answered(new Answers(['settings' => $settings]))
        ->contribute($plan, $project, $report);

    (new Applier)->apply($plan, $project, $report);

    return [$project, $plan, $report];
}

it('offers a dark mode switch to every kit', function (string $kit): void {
    expect((new DarkModeSwitch)->appliesTo(detectFixture($kit)->targeting(new FluxLibrary)))->toBeTrue();
})->with(starterKits());

it('stops offering one to a project that already has it', function (): void {
    $root = copyFixture('livewire');

    file_put_contents($root.'/'.DarkModeSwitch::WHERE, "<button></button>\n");

    expect((new DarkModeSwitch)->appliesTo((new ProjectDetector)->detect($root)))->toBeFalse();
});

it('writes every shape, and renders one in every app shell', function (): void {
    [$project] = runSwitch();

    expect($project->get(DarkModeSwitch::WHERE))
        ->toContain("@props(['variant' => '".DarkModeSwitch::DEFAULT->value."'])")
        ->toContain("@case('cycle')")
        ->toContain("@case('segmented')")
        ->toContain('@click="$flux.appearance = $flux.dark ? \'light\' : \'dark\'"')
        ->toContain('<span class="dark:hidden"><flux:icon.moon class="size-5" /></span>');

    foreach (appLayouts($project) as $path) {
        $source = $project->get($path);

        // Every shell that renders a user menu renders the switch above it, and
        // the delegating layout — which renders neither — is left alone.
        expect(str_contains($source, '<x-dark-mode-switch'))
            ->toBe(str_contains($source, '<x-desktop-user-menu'));
    }
});

it('renders the switch at the foot of the sidebar, above the menu it belongs with', function (): void {
    [$project] = runSwitch();

    expect($project->get('resources/views/layouts/app/sidebar.blade.php'))->toContain(implode("\n", [
        '            </flux:sidebar.nav>',
        '',
        '            <x-dark-mode-switch variant="segmented" class="w-full" />',
        '',
        '            <x-desktop-user-menu class="hidden lg:block" :name="auth()->user()->name" />',
    ]));
});

it('gives each shell of each kit the shape that suits it', function (string $kit): void {
    [$project] = runSwitch($kit);

    // Three segments across the sidebar column, one icon in the header bar.
    expect($project->get('resources/views/layouts/app/sidebar.blade.php'))
        ->toContain('<x-dark-mode-switch variant="segmented" class="w-full" />')
        ->and($project->get('resources/views/layouts/app/header.blade.php'))
        ->toContain('<x-dark-mode-switch variant="cycle" />');
})->with(starterKits());

it('binds the switch to the runtime of the library the run ends on', function (): void {
    [$flux] = runSwitch();
    [$sheaf] = runSwitch(target: new SheafLibrary);

    expect($flux->get(DarkModeSwitch::WHERE))
        ->toContain('x-model="$flux.appearance"')
        ->toContain('<flux:radio value="system" icon="computer-desktop"');

    // Sheaf has no `$flux` at all, and writing its stored theme is a call rather
    // than an assignment — so the switch is written against `$theme` rather than
    // written in Flux and left for the migration's rebind to translate.
    expect($sheaf->get(DarkModeSwitch::WHERE))
        ->toContain('x-model="$theme.storedTheme" x-on:change="$theme.setTheme($event.target.value)"')
        ->toContain('<x-ui.radio.item value="system" icon="computer-desktop"')
        ->not->toContain('$flux');
});

it('spells the switch icons in the set the run is heading for', function (): void {
    [$lucide] = runSwitch(icons: IconStrategy::Lucide);
    [$phosphor] = runSwitch(target: new SheafLibrary, icons: IconStrategy::Phosphor);

    expect($lucide->get(DarkModeSwitch::WHERE))
        ->toContain('<flux:icon.monitor class="size-5" />')
        ->not->toContain('computer-desktop')
        // And the artwork to draw them with, which is what a Flux project reads
        // a Lucide name out of.
        ->and($lucide->get('resources/views/flux/icon/monitor.blade.php'))->toContain('Credit: Lucide');

    expect($phosphor->get(DarkModeSwitch::WHERE))->toContain('<x-ui.icon name="ps:desktop" class="size-5" />');
});

it('leaves the switch\'s overrides to the icon pass where it is already writing them', function (): void {
    // All three appearances are named by the kit's own settings page, so on a
    // stock kit the Lucide pass is already generating every override this task
    // would have brought. The same file planned twice is a preview line
    // promising work nobody needs.
    $project = detectFixture('livewire')->targeting(new FluxLibrary)->withIcons(IconStrategy::Lucide);
    $plan = new Plan;
    $report = new Report;

    (new FluxLibrary)->planIcons($plan, $project, IconStrategy::Lucide, $report);
    (new DarkModeSwitch)->contribute($plan, $project, $report);

    $lines = $plan->describe();

    expect(array_filter($lines, fn (string $line): bool => str_contains($line, 'flux/icon/monitor.blade.php')))
        ->toHaveCount(1);
});

it('offers nothing where it could not draw the three appearances', function (): void {
    $project = detectFixture('livewire')->targeting(new FluxLibrary)->withIcons(IconStrategy::Lucide);
    $task = new DarkModeSwitch(generator: emptyBundle());
    $plan = new Plan;
    $report = new Report;

    $task->contribute($plan, $project, $report);

    expect($task->appliesTo($project))->toBeFalse()
        ->and($plan->isEmpty())->toBeTrue()
        ->and(implode("\n", $report->warnings()))->toContain('cannot spell all three appearances');
});

it('says so rather than writing a switch for a runtime it does not know', function (): void {
    $library = Mockery::mock(Library::class);
    $library->shouldReceive('key')->andReturn('nobody');
    $library->shouldReceive('label')->andReturn('Nobody');

    $project = detectFixture('livewire')->targeting($library);
    $plan = new Plan;
    $report = new Report;

    (new DarkModeSwitch)->contribute($plan, $project, $report);

    expect($plan->isEmpty())->toBeTrue()
        ->and(implode("\n", $report->warnings()))->toContain('how Nobody holds the appearance');
});

it('says in the report which shape each shell is wearing', function (): void {
    [, , $report] = runSwitch();

    expect(implode("\n", $report->notes()))
        ->toContain('a segmented control in the sidebar')
        ->toContain('a cycling icon button in the header');
});

it('asks nothing about the shape, and one thing about the settings', function (): void {
    $root = useKit('livewire');

    // The prompt queue below holds no answer for a question about the shape, so
    // the run only gets this far if no such question was ever put.
    $this->artisan('refit', ['--force' => true])
        ->expectsQuestion('Which component library should this project end up on?', 'flux')
        ->expectsQuestion('Add Flux Pro to this project?', false)
        ->expectsQuestion('The kit ships Heroicons with a few Lucide icons vendored in. What would you like?', 'keep')
        ->expectsQuestion('Which layout should the signed-in pages use?', 'sidebar')
        ->expectsQuestion('Which layout should the login and registration pages use?', 'simple')
        ->expectsQuestion('Which tasks would you like to run?', ['dark-mode-switch'])
        ->expectsQuestion('And the appearance page in the settings?', DarkModeSwitch::KEEP)
        ->expectsQuestion('Apply these changes?', true)
        ->expectsQuestion('Remove refit from this project now?', false)
        ->assertSuccessful();

    expect(file_get_contents($root.'/'.DarkModeSwitch::WHERE))->toContain('<flux:radio.group')
        ->and(file_get_contents($root.'/resources/views/layouts/app/sidebar.blade.php'))
        ->toContain('<x-dark-mode-switch variant="segmented" class="w-full" />')
        // Kept, which is the default and what the kit does.
        ->and(file_exists($root.'/resources/views/pages/settings/⚡appearance.blade.php'))->toBeTrue();
});

it('removes the appearance page, its route and its row when that is the answer', function (string $kit): void {
    [$project] = runSwitch($kit, settings: DarkModeSwitch::REMOVE);

    $views = array_filter(
        $project->blades(),
        fn (string $path): bool => str_contains($path, 'settings/') && str_contains($path, 'appearance'),
    );

    expect($views)->toBe([])
        ->and($project->get('routes/settings.php'))->not->toContain(DarkModeSwitch::ROUTE)
        // Including the import the class-component kit's route needed, which has
        // nothing left to name.
        ->and($project->get('routes/settings.php'))->not->toContain('Settings\\Appearance;')
        ->and($project->livewireClasses())->not->toContain('app/Livewire/Settings/Appearance.php');

    foreach ($project->blades() as $path) {
        expect($project->get($path))->not->toContain("route('".DarkModeSwitch::ROUTE."')");
    }
})->with(starterKits());

it('leaves the appearance page where it is unless it is told to', function (): void {
    [$project] = runSwitch();

    expect($project->exists('resources/views/pages/settings/⚡appearance.blade.php'))->toBeTrue()
        ->and($project->get('routes/settings.php'))->toContain(DarkModeSwitch::ROUTE);
});

it('points the tests that named the page at another route behind the same middleware', function (): void {
    // The kit's own EmailVerificationTest uses the appearance page as an example
    // of a page behind the `verified` middleware, and the security page is
    // another one — so the test keeps asking what it was written to ask.
    [$project, , $report] = runSwitch(settings: DarkModeSwitch::REMOVE);
    $test = $project->get('tests/Feature/Auth/EmailVerificationTest.php');

    expect($test)->toContain("route('".DarkModeSwitch::INSTEAD."')")
        ->not->toContain(DarkModeSwitch::ROUTE)
        // And nothing else in the file moved with it.
        ->toContain("route('verification.notice')")
        ->and(implode("\n", $report->notes()))
        ->toContain('tests/Feature/Auth/EmailVerificationTest.php')
        ->and($report->warnings())->toBe([]);
});

it('names application code pointing at the page rather than repointing it', function (): void {
    // Where a test names an example, application code names a destination — and
    // which destination it should be now is not refit's to decide.
    $root = copyFixture('livewire');

    file_put_contents($root.'/app/Providers/AppearanceRedirect.php', "<?php\n\nreturn route('".DarkModeSwitch::ROUTE."');\n");

    $project = (new ProjectDetector)->detect($root)->targeting(new FluxLibrary);
    $plan = new Plan;
    $report = new Report;

    (new DarkModeSwitch)->answered(new Answers(['settings' => DarkModeSwitch::REMOVE]))
        ->contribute($plan, $project, $report);

    expect(implode("\n", $report->warnings()))
        ->toContain('app/Providers/AppearanceRedirect.php')
        ->toContain('it will throw where the page used to be')
        ->not->toContain('EmailVerificationTest');
});

it('asks nothing about a settings page that is not there', function (): void {
    $root = copyFixture('livewire');

    unlink($root.'/resources/views/pages/settings/⚡appearance.blade.php');

    expect((new DarkModeSwitch)->questions((new ProjectDetector)->detect($root)))->toBe([]);
});

it('reads what becomes of the settings page out of --answers', function (): void {
    $root = useKit('livewire');

    $this->artisan('refit', [
        '--force' => true,
        '--answers' => json_encode([
            'tasks' => ['dark-mode-switch'],
            'dark-mode-switch' => ['settings' => DarkModeSwitch::REMOVE],
        ]),
    ])->assertSuccessful();

    expect(file_exists($root.'/resources/views/pages/settings/⚡appearance.blade.php'))->toBeFalse()
        ->and(file_get_contents($root.'/resources/views/pages/settings/layout.blade.php'))
        ->not->toContain('appearance');
});

it('moves the switch in with the chrome when the folders task runs too', function (): void {
    // The switch is written as a loose component and renamed with every other
    // reference when the folders move, which only works because the task order
    // in config/refit.php puts this task's own edit ahead of that rename.
    $root = useKit('livewire');

    $this->artisan('refit', [
        '--force' => true,
        '--answers' => json_encode([
            'tasks' => ['dark-mode-switch', 'namespace-components'],
        ]),
    ])->assertSuccessful();

    expect(file_exists($root.'/resources/views/components/layout/dark-mode-switch.blade.php'))->toBeTrue()
        ->and(file_exists($root.'/'.DarkModeSwitch::WHERE))->toBeFalse()
        ->and(file_get_contents($root.'/resources/views/layouts/app/sidebar.blade.php'))
        ->toContain('<x-layout.dark-mode-switch variant="segmented" class="w-full" />');
});

/**
 * The profile image task with one answer, over a copy of a fixture that already
 * has the storage link.
 *
 * The link is faked rather than made, so the plan is files and nothing else:
 * `storage:link` is an artisan command, and a fixture has no vendor directory
 * for artisan to boot out of. The planning of it is asserted on its own below.
 *
 * @return array{Project, Report}
 */
function runProfileImage(string $kit, string $chrome = ProfileImage::IMAGE): array
{
    $root = copyFixture($kit);

    @mkdir($root.'/public/storage', 0755, true);

    $project = (new ProjectDetector)->detect($root);
    $plan = new Plan;
    $report = new Report;

    (new ProfileImage)->answered(new Answers(['chrome' => $chrome]))->contribute($plan, $project, $report);

    (new Applier)->apply($plan, $project, $report);

    return [$project, $report];
}

/**
 * The profile view of a kit, wherever that variation keeps it.
 */
function profilePage(Project $project): string
{
    foreach ($project->blades() as $path) {
        if (str_contains($project->get($path), 'wire:submit="updateProfileInformation"')) {
            return $project->get($path);
        }
    }

    return '';
}

it('offers the profile image to every kit whose avatar is the application\'s own', function (string $kit): void {
    // The WorkOS variations already have an `avatar`, filled from AuthKit on
    // every sign-in. An uploader over the top of that writes into a column
    // WorkOS overwrites the next time you log in.
    expect((new ProfileImage)->appliesTo(detectFixture($kit)))->toBe(! str_contains($kit, 'workos'));
})->with(starterKits());

it('stops offering it once the model can resolve an image', function (): void {
    [$project] = runProfileImage('livewire');

    expect((new ProfileImage)->appliesTo($project))->toBeFalse();
});

it('writes the uploader as one file where the kit keeps a component in one', function (): void {
    [$project] = runProfileImage('livewire');

    expect($project->exists('resources/views/components/settings/⚡profile-image.blade.php'))->toBeTrue()
        ->and($project->exists('app/Livewire/Settings/ProfileImage.php'))->toBeFalse()
        // In `components/`, not `pages/settings/`: nothing routes to an uploader,
        // and the kit's own ⚡team-switcher is the precedent.
        ->and($project->exists('resources/views/pages/settings/⚡profile-image.blade.php'))->toBeFalse();
});

it('writes a class and a view where the kit keeps them apart', function (): void {
    [$project] = runProfileImage('livewire-class-components');

    expect($project->get('app/Livewire/Settings/ProfileImage.php'))
        ->toContain('namespace App\Livewire\Settings;')
        ->toContain('class ProfileImage extends Component')
        ->toContain('use WithFileUploads;')
        ->and($project->get('resources/views/livewire/settings/profile-image.blade.php'))
        ->toStartWith('<section')
        ->and($project->exists('resources/views/components/settings/⚡profile-image.blade.php'))->toBeFalse();
});

it('answers to the same tag whichever shape the kit is', function (string $kit): void {
    [$project] = runProfileImage($kit);

    expect(profilePage($project))->toContain('<livewire:'.Uploader::COMPONENT.' />');
})->with(['livewire', 'livewire-class-components']);

it('gives the users table somewhere to keep the path', function (): void {
    [$project] = runProfileImage('livewire');

    $migrations = glob($project->path('database/migrations').'/*_add_avatar_to_users_table.php');

    expect($migrations)->toHaveCount(1)
        ->and(file_get_contents((string) $migrations[0]))
        ->toContain("Schema::table('users', function (Blueprint \$table) {")
        // Nullable, because every row that is already there has no image — and
        // because no image is a state the application keeps for good.
        ->toContain("\$table->string('avatar')->nullable();")
        ->toContain("\$table->dropColumn('avatar');");
});

it('names the migration for the moment the plan was built', function (): void {
    $plan = new Plan;

    (new ProfileImage(timestamp: '2026_11_28_120000'))->contribute($plan, detectFixture('livewire'), new Report);

    expect($plan->describe())
        ->toContain('  write  database/migrations/2026_11_28_120000_add_avatar_to_users_table.php (a nullable avatar on users)');
});

it('teaches the model to turn the stored path into a URL', function (): void {
    [$project] = runProfileImage('livewire');
    $model = $project->get(ResolveAvatarUrl::MODEL);

    expect($model)
        ->toContain('public function avatarUrl(): ?string')
        // The disk is named rather than left to FILESYSTEM_DISK, which a fresh
        // Laravel application leaves on `local`.
        ->toContain("Storage::disk('public')->url(\$this->avatar)")
        // And the two things a method needs to be: an import that resolves it,
        // and a column the next PHPStan run knows about.
        ->toContain('use Illuminate\Support\Facades\Storage;')
        ->toContain(' * @property string|null $avatar');

    // In its alphabetical place among the imports, and with the columns rather
    // than after the timestamps — both of which Pint would not fix for us,
    // because Pint may not be installed.
    expect(strpos($model, 'use Illuminate\Support\Facades\Storage;'))
        ->toBeGreaterThan(strpos($model, 'use Illuminate\Support\Carbon;'))
        ->toBeLessThan(strpos($model, 'use Illuminate\Support\Str;'))
        ->and(strpos($model, '@property string|null $avatar'))
        ->toBeLessThan(strpos($model, '@property Carbon|null $created_at'));
});

it('leaves a model that already resolves one alone', function (): void {
    [$project, $report] = runProfileImage('livewire');
    $before = $project->get(ResolveAvatarUrl::MODEL);
    $second = new Report;

    (new ResolveAvatarUrl)->apply($project, $second);

    expect($project->get(ResolveAvatarUrl::MODEL))->toBe($before)
        ->and($report->warnings())->toBe([])
        ->and(implode("\n", $second->notes()))->toContain('already has an avatarUrl()');
});

it('renders the uploader above the form, and keeps the page\'s promise true', function (string $kit): void {
    [$project] = runProfileImage($kit);
    $page = profilePage($project);

    // Above the form, because a profile reads top to bottom and the image is the
    // first thing on it.
    expect(strpos($page, '<livewire:settings.profile-image />'))
        ->toBeLessThan(strpos($page, '<form wire:submit="updateProfileInformation"'))
        // The subheading was a promise about what the page holds, and the page
        // holds a third thing now.
        ->and($page)->toContain(":subheading=\"__('Update your name, email address and profile image')\"")
        ->not->toContain(":subheading=\"__('Update your name and email address')\"");
})->with(['livewire', 'livewire-class-components', 'livewire-teams']);

it('shows the image everywhere the chrome drew the user\'s initials', function (): void {
    [$project, $report] = runProfileImage('livewire');

    expect($project->get('resources/views/components/desktop-user-menu.blade.php'))
        // Flux's profile component takes the image as `avatar` and hands it to
        // the avatar it renders inside itself; an avatar takes it as `src`.
        ->toContain(':avatar="auth()->user()->avatarUrl()"')
        ->toContain(':src="auth()->user()->avatarUrl()"')
        // Beside the initials rather than instead of them: both libraries fall
        // back to the initials when the source is null, which is every user who
        // has not uploaded one.
        ->toContain(':initials="auth()->user()->initials()"')
        ->and($project->get('resources/views/layouts/app/sidebar.blade.php'))
        ->toContain(':avatar="auth()->user()->avatarUrl()"')
        ->toContain(':src="auth()->user()->avatarUrl()"')
        ->and(implode("\n", $report->notes()))
        ->toContain('shows the uploaded image in 4 place(s)');
});

it('leaves the initials in the chrome when that is the answer', function (): void {
    [$project] = runProfileImage('livewire', ProfileImage::INITIALS);

    expect($project->get('resources/views/components/desktop-user-menu.blade.php'))
        ->toContain(':initials="auth()->user()->initials()"')
        ->not->toContain('avatarUrl()')
        // The settings page shows it either way — a control that does not show
        // you what you just chose is not a control.
        ->and($project->get('resources/views/components/settings/⚡profile-image.blade.php'))
        ->toContain(':src="auth()->user()->avatarUrl()"');
});

it('leaves the avatars that are not the signed-in user alone', function (): void {
    [$project] = runProfileImage('livewire-teams');

    // A team's initials, and the member list's `$member['initials']`, are other
    // people — the attribute is what tells them apart, not the tag.
    expect($project->get('resources/views/pages/teams/⚡edit.blade.php'))
        ->toContain(':initials="$member[\'initials\']"')
        ->not->toContain('avatarUrl()')
        ->and($project->get('resources/views/components/⚡team-switcher.blade.php'))
        ->not->toContain('avatarUrl()');
});

it('asks nothing of a chrome that draws no initials', function (): void {
    $root = copyFixture('livewire');

    foreach ((new ProjectDetector)->detect($root)->blades() as $path) {
        file_put_contents(
            $root.'/'.$path,
            str_replace(
                ':initials="auth()->user()->initials()"',
                ':name="auth()->user()->name"',
                (string) file_get_contents($root.'/'.$path),
            ),
        );
    }

    expect((new ProfileImage)->questions((new ProjectDetector)->detect($root)))->toBe([]);
});

it('offers the image and the initials, and takes the image where nothing answered', function (): void {
    $question = (new ProfileImage)->questions(detectFixture('livewire'))[0];

    expect(array_keys($question->options))->toBe([ProfileImage::IMAGE, ProfileImage::INITIALS])
        ->and($question->default())->toBe(ProfileImage::IMAGE);
});

it('links the public disk only where nothing has linked it yet', function (): void {
    $plan = new Plan;

    (new ProfileImage)->contribute($plan, detectFixture('livewire'), new Report);

    expect($plan->describe())
        ->toContain('  run    php artisan storage:link (Linking the public disk into public/storage)');

    $root = copyFixture('livewire');

    @mkdir($root.'/public/storage', 0755, true);

    $linked = new Plan;

    (new ProfileImage)->contribute($linked, (new ProjectDetector)->detect($root), new Report);

    expect(implode("\n", $linked->describe()))->not->toContain('storage:link');
});

it('says the migration is still to run', function (): void {
    [, $report] = runProfileImage('livewire');

    expect(implode("\n", $report->notes()))
        ->toContain('Run `php artisan migrate` to add the avatar column');
});

it('writes the uploader in Sheaf\'s components on a run heading there', function (): void {
    $root = sheafKit('livewire');

    @mkdir($root.'/public/storage', 0755, true);

    $this->artisan('refit', [
        '--force' => true,
        '--answers' => json_encode([
            'library' => 'sheaf',
            'icons' => 'heroicons',
            'tasks' => ['profile-image'],
        ]),
    ])->assertSuccessful();

    // Written in Flux's components and translated by the migration, unlike the
    // developer logins: this lands in the write stage, and the rename runs after
    // it.
    expect(file_get_contents($root.'/resources/views/components/settings/⚡profile-image.blade.php'))
        ->toContain('<x-ui.avatar')
        ->toContain('<x-ui.button')
        ->toContain('<x-ui.error name="avatar" />')
        // Flux's quiet button is Sheaf's ghost, which the same table translates.
        ->toContain('variant="ghost"')
        ->not->toContain('flux:')
        // And the toast, which is PHP rather than markup: Sheaf's toast listens
        // for a browser event Flux's facade never dispatches.
        ->toContain("\$this->dispatch('notify'");

    // The chrome Sheaf rewrote from refit's own stubs shows the image too, which
    // is what one table of tag names in both spellings buys.
    expect(file_get_contents($root.'/resources/views/components/desktop-user-menu.blade.php'))
        ->toContain(':src="auth()->user()->avatarUrl()"');
});
