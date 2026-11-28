<?php

declare(strict_types=1);

use Onelegstudios\Refit\Contracts\Task;
use Onelegstudios\Refit\Layouts\LayoutChoice;
use Onelegstudios\Refit\Layouts\LayoutFamily;
use Onelegstudios\Refit\Libraries\SheafLibrary;
use Onelegstudios\Refit\Plan\Applier;
use Onelegstudios\Refit\Plan\Plan;
use Onelegstudios\Refit\Plan\Report;
use Onelegstudios\Refit\Project\Project;
use Onelegstudios\Refit\Project\ProjectDetector;
use Onelegstudios\Refit\Questions\Answers;
use Onelegstudios\Refit\Questions\Question;
use Onelegstudios\Refit\Tasks\FlattenLayouts;
use Onelegstudios\Refit\Tasks\KeepOneLayout;

/**
 * The layout answers attached to a throwaway copy of a fixture.
 *
 * @param  array<string, string>  $chosen  family => layout
 */
function withLayouts(array $chosen, string $kit = 'livewire', ?string $root = null): Project
{
    return (new ProjectDetector)
        ->detect($root ?? copyFixture($kit))
        ->rendering(new LayoutChoice(new Answers($chosen)));
}

/**
 * The layout choice planned and applied, with any tasks running alongside it.
 *
 * @param  array<string, string>  $chosen
 * @param  list<Task>  $tasks
 * @return array{Project, Report}
 */
function applyLayouts(array $chosen, string $kit = 'livewire', array $tasks = [], ?Project $project = null): array
{
    $project ??= withLayouts($chosen, $kit);
    $plan = new Plan;
    $report = new Report;

    $project->layouts?->contribute($plan, $project, $report);

    foreach ($tasks as $task) {
        $task->contribute($plan, $project, $report);
    }

    (new Applier)->apply($plan, $project, $report);

    return [$project, $report];
}

/**
 * The questions the choice would put, keyed by family.
 *
 * @return array<string, Question>
 */
function layoutQuestions(Project $project): array
{
    $questions = [];

    foreach (LayoutChoice::questions($project) as $question) {
        $questions[$question->key] = $question;
    }

    return $questions;
}

it('offers every layout the kit ships, defaulting to the one it renders', function (string $kit): void {
    $questions = layoutQuestions(detectFixture($kit));

    expect(array_keys($questions))->toBe(['app', 'auth'])
        ->and(array_keys($questions['app']->options))->toBe(['header', 'sidebar'])
        ->and($questions['app']->default())->toBe('sidebar')
        ->and(array_keys($questions['auth']->options))->toBe(['card', 'simple', 'split'])
        ->and($questions['auth']->default())->toBe('simple');
})->with(starterKits());

it('describes each layout rather than naming the file', function (): void {
    $questions = layoutQuestions(detectFixture('livewire'));

    expect($questions['app']->options['header'])->toContain('navigation across the top')
        ->and($questions['auth']->options['split'])->toContain('beside a dark panel');
});

it('asks nothing about a family with one layout left', function (): void {
    $root = copyFixture('livewire');
    unlink($root.'/resources/views/layouts/app/header.blade.php');

    expect(array_keys(layoutQuestions((new ProjectDetector)->detect($root))))->toBe(['auth']);
});

it('asks nothing when it cannot tell what the delegating layout renders', function (): void {
    $root = copyFixture('livewire');
    file_put_contents($root.'/resources/views/layouts/app.blade.php', "{{ \$slot }}\n");

    expect(array_keys(layoutQuestions((new ProjectDetector)->detect($root))))->toBe(['auth']);
});

it('points the delegating layouts at the layouts that were chosen', function (string $kit): void {
    [$project, $report] = applyLayouts(['app' => 'header', 'auth' => 'split'], $kit);

    expect($project->get('resources/views/layouts/app.blade.php'))
        ->toContain('<x-layouts::app.header :title="$title ?? null">')
        ->toContain('</x-layouts::app.header>')
        ->not->toContain('app.sidebar')
        ->and($project->get('resources/views/layouts/auth.blade.php'))
        ->toContain('<x-layouts::auth.split :title="$title ?? null">')
        ->toContain('</x-layouts::auth.split>')
        ->not->toContain('auth.simple')
        ->and($report->warnings())->toBe([]);
})->with(starterKits());

it('leaves the layouts themselves where they are', function (): void {
    [$project] = applyLayouts(['app' => 'header', 'auth' => 'split']);

    expect($project->exists('resources/views/layouts/app/sidebar.blade.php'))->toBeTrue()
        ->and($project->exists('resources/views/layouts/auth/simple.blade.php'))->toBeTrue();
});

it('plans nothing when the answer is the layout the kit already renders', function (): void {
    $project = withLayouts(['app' => 'sidebar', 'auth' => 'simple']);
    $plan = new Plan;

    $project->layouts?->contribute($plan, $project, new Report);

    expect($plan->isEmpty())->toBeTrue();
});

it('caps the main at the content width for the header layout', function (): void {
    [$project] = applyLayouts(['app' => 'header']);

    expect($project->get('resources/views/layouts/app.blade.php'))->toContain('<flux:main container>');
});

it('uncaps it again when the sidebar layout comes back', function (): void {
    $root = copyFixture('livewire');
    $delegate = $root.'/resources/views/layouts/app.blade.php';

    file_put_contents($delegate, str_replace(
        ['app.sidebar', '<flux:main>'],
        ['app.header', '<flux:main container>'],
        (string) file_get_contents($delegate),
    ));

    [$project] = applyLayouts([], 'livewire', project: withLayouts(['app' => 'sidebar'], root: $root));

    expect($project->get('resources/views/layouts/app.blade.php'))
        ->toContain('<x-layouts::app.sidebar ')
        ->toContain('<flux:main>')
        ->not->toContain('container');
});

it('leaves the main alone on a project heading for Sheaf, which renders its own', function (): void {
    $project = withLayouts(['app' => 'header'])->targeting(new SheafLibrary);

    [$project] = applyLayouts([], project: $project);

    expect($project->get('resources/views/layouts/app.blade.php'))
        ->toContain('<x-layouts::app.header ')
        ->toContain('<flux:main>')
        ->not->toContain('container');
});

it('refuses to render a layout that is not there', function (): void {
    [$project, $report] = applyLayouts(['app' => 'nothing-like-it']);

    expect($project->get('resources/views/layouts/app.blade.php'))->toContain('app.sidebar')
        ->and($report->warnings())->toHaveCount(1)
        ->and($report->warnings()[0])->toContain('there is no resources/views/layouts/app/nothing-like-it.blade.php');
});

it('reads the layout a run will render off disk when nobody chose one', function (): void {
    $project = detectFixture('livewire');

    expect($project->layouts)->toBeNull()
        ->and($project->renders('app'))->toBe('sidebar')
        ->and($project->renders('auth'))->toBe('simple');
});

it('reads it off disk rather than honouring an answer naming a missing layout', function (): void {
    expect(withLayouts(['app' => 'nothing-like-it'])->renders('app'))->toBe('sidebar');
});

it('deletes the layouts you did not choose rather than the one you did', function (string $kit): void {
    [$project, $report] = applyLayouts(['app' => 'header', 'auth' => 'card'], $kit, [new KeepOneLayout]);

    expect($project->exists('resources/views/layouts/app/header.blade.php'))->toBeTrue()
        ->and($project->exists('resources/views/layouts/app/sidebar.blade.php'))->toBeFalse()
        ->and($project->exists('resources/views/layouts/auth/card.blade.php'))->toBeTrue()
        ->and($project->exists('resources/views/layouts/auth/simple.blade.php'))->toBeFalse()
        ->and($project->exists('resources/views/layouts/auth/split.blade.php'))->toBeFalse()
        ->and($project->get('resources/views/layouts/app.blade.php'))->toContain('app.header')
        ->and($report->warnings())->toBe([]);
})->with(starterKits());

it('says which layout it is keeping in the plan it shows', function (): void {
    $project = withLayouts(['app' => 'header']);
    $plan = new Plan;

    (new KeepOneLayout)->contribute($plan, $project, new Report);

    expect(array_map(fn ($action): string => $action->describe(), $plan->actions()))
        ->toContain('delete resources/views/layouts/app/sidebar.blade.php (keeping "header")');
});

it('folds the layout that was chosen into the delegating layout', function (string $kit): void {
    [$project, $report] = applyLayouts(['app' => 'header'], $kit, [new FlattenLayouts]);

    expect($project->get('resources/views/layouts/app.blade.php'))
        ->toStartWith('<!DOCTYPE html>')
        ->toContain('<flux:navbar ')
        ->toContain("        <flux:main container>\n            {{ \$slot }}\n        </flux:main>\n")
        ->not->toContain('x-layouts::')
        ->and($project->exists('resources/views/layouts/app-sidebar.blade.php'))->toBeTrue()
        ->and($project->exists('resources/views/layouts/app-header.blade.php'))->toBeFalse()
        ->and($report->warnings())->toBe([]);
})->with(starterKits());

it('names the families the kit ships, app first', function (): void {
    expect(LayoutFamily::FAMILIES)->toBe(['app', 'auth']);
});

it('takes the layout choice out of --answers without prompting', function (): void {
    $root = useKit('livewire');

    $this->artisan('refit', [
        '--force' => true,
        '--answers' => json_encode([
            'icons' => 'keep',
            'layouts' => ['app' => 'header', 'auth' => 'split'],
            'tasks' => ['single-layout'],
        ]),
    ])->assertSuccessful();

    expect(file_get_contents($root.'/resources/views/layouts/app.blade.php'))
        ->toContain('<x-layouts::app.header')
        ->and(file_get_contents($root.'/resources/views/layouts/auth.blade.php'))
        ->toContain('<x-layouts::auth.split')
        ->and(is_file($root.'/resources/views/layouts/app/sidebar.blade.php'))->toBeFalse()
        ->and(is_file($root.'/resources/views/layouts/auth/simple.blade.php'))->toBeFalse()
        ->and(is_file($root.'/resources/views/layouts/app/header.blade.php'))->toBeTrue()
        ->and(is_file($root.'/resources/views/layouts/auth/split.blade.php'))->toBeTrue();
});

it('shows the switch in the plan without making it on a dry run', function (): void {
    $root = useKit('livewire');
    $before = (string) file_get_contents($root.'/resources/views/layouts/app.blade.php');

    $this->artisan('refit', [
        '--force' => true,
        '--dry-run' => true,
        '--answers' => json_encode([
            'icons' => 'keep',
            'layouts' => ['app' => 'header', 'auth' => 'split'],
            'tasks' => ['single-layout'],
        ]),
    ])
        ->expectsOutputToContain('render <x-layouts::app.header> instead of <x-layouts::app.sidebar>')
        ->expectsOutputToContain('cap <flux:main> at the content width')
        ->expectsOutputToContain('delete resources/views/layouts/app/sidebar.blade.php (keeping "header")')
        ->assertSuccessful();

    expect(file_get_contents($root.'/resources/views/layouts/app.blade.php'))->toBe($before)
        ->and(is_file($root.'/resources/views/layouts/app/sidebar.blade.php'))->toBeTrue();
});

it('keeps the layout the kit renders when --answers says nothing about layouts', function (): void {
    $root = useKit('livewire');

    $this->artisan('refit', [
        '--force' => true,
        '--answers' => json_encode(['icons' => 'keep', 'tasks' => ['single-layout']]),
    ])->assertSuccessful();

    expect(is_file($root.'/resources/views/layouts/app/sidebar.blade.php'))->toBeTrue()
        ->and(is_file($root.'/resources/views/layouts/app/header.blade.php'))->toBeFalse();
});

it('asks which layouts to use before it asks about the tasks', function (): void {
    $root = useKit('livewire');

    $this->artisan('refit', ['--force' => true])
        ->expectsQuestion('Which component library should this project end up on?', 'flux')
        ->expectsQuestion('Add Flux Pro to this project?', false)
        ->expectsQuestion('The kit ships Heroicons with a few Lucide icons vendored in. What would you like?', 'keep')
        ->expectsQuestion('Which layout should the signed-in pages use?', 'header')
        ->expectsQuestion('Which layout should the login and registration pages use?', 'card')
        ->expectsQuestion('Which tasks would you like to run?', [])
        ->expectsOutputToContain('render <x-layouts::app.header>')
        ->expectsQuestion('Apply these changes?', true)
        ->expectsQuestion('Remove refit from this project now?', false)
        ->assertSuccessful();

    expect(file_get_contents($root.'/resources/views/layouts/app.blade.php'))
        ->toContain('<x-layouts::app.header')
        ->and(file_get_contents($root.'/resources/views/layouts/auth.blade.php'))
        ->toContain('<x-layouts::auth.card');
});
