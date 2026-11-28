<?php

declare(strict_types=1);

use Onelegstudios\Refit\Libraries\Flux\Pro;
use Onelegstudios\Refit\Libraries\FluxLibrary;
use Onelegstudios\Refit\Libraries\SheafLibrary;
use Onelegstudios\Refit\Plan\Plan;
use Onelegstudios\Refit\Plan\Stage;
use Onelegstudios\Refit\Project\ProjectDetector;
use Onelegstudios\Refit\Tasks\RemoveFluxProSource;

/**
 * The Dependencies stage a Flux Pro answer contributes, as described lines.
 *
 * @return list<string>
 */
function proSteps(string $root, Pro $pro): array
{
    $plan = new Plan;

    $pro->contribute($plan, (new ProjectDetector)->detect($root));

    return array_map(
        fn ($action): string => $action->describe(),
        $plan->grouped()[Stage::Dependencies->name] ?? [],
    );
}

/**
 * Point Composer's credential lookup at a directory of this test's own, and
 * hand back the undo — otherwise whether the licence prompts appear depends on
 * whoever is running the suite.
 */
function withComposerHome(string $path): Closure
{
    $home = getenv('COMPOSER_HOME');
    $auth = getenv('COMPOSER_AUTH');

    putenv('COMPOSER_HOME='.$path);
    putenv('COMPOSER_AUTH=');

    return static function () use ($home, $auth): void {
        is_string($home) ? putenv('COMPOSER_HOME='.$home) : putenv('COMPOSER_HOME');
        is_string($auth) ? putenv('COMPOSER_AUTH='.$auth) : putenv('COMPOSER_AUTH');
    };
}

it('offers the paid tier only to a project staying on Flux without it', function (): void {
    $project = detectFixture('livewire');

    // Before the library question has been answered there is no target, so
    // there is nothing to offer an upgrade to yet.
    expect(Pro::offered($project))->toBeFalse()
        ->and(Pro::offered($project->targeting(new FluxLibrary)))->toBeTrue()
        // Buying a licence for the library the run is about to remove.
        ->and(Pro::offered($project->targeting(new SheafLibrary)))->toBeFalse();
});

it('says nothing to a project that already has Flux Pro', function (): void {
    $root = copyFixture('livewire');
    $manifest = json_decode((string) file_get_contents($root.'/composer.json'), true);
    $manifest['require'][FluxLibrary::PRO_PACKAGE] = '^2.0';

    file_put_contents($root.'/composer.json', (string) json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

    expect(Pro::offered((new ProjectDetector)->detect($root)->targeting(new FluxLibrary)))->toBeFalse();
});

it('stores the licence, adds the repository and requires the package, in that order', function (): void {
    $root = copyFixture('livewire');
    $steps = implode("\n", proSteps($root, new Pro('dev@example.com', 'flux-licence-key')));

    expect($steps)->toContain('composer config --auth http-basic.composer.fluxui.dev dev@example.com')
        ->toContain('composer config repositories.flux-pro composer https://composer.fluxui.dev')
        ->toContain('composer require livewire/flux-pro');

    // Each one needs the last to have worked: no repository, nothing to
    // authenticate against; no credentials, a 401 instead of a package.
    expect(strpos($steps, '--auth'))->toBeLessThan(strpos($steps, 'repositories.flux-pro'))
        ->and(strpos($steps, 'repositories.flux-pro'))->toBeLessThan(strpos($steps, 'composer require'));
});

it('never writes the licence key down', function (): void {
    $root = copyFixture('livewire');
    $steps = implode("\n", proSteps($root, new Pro('dev@example.com', 'flux-licence-key')));

    // The plan is printed, echoed as it runs, and written to REFIT-NOTES.md when
    // something goes wrong. The process gets the key; none of those three do.
    expect($steps)->not->toContain('flux-licence-key')
        ->and($steps)->toContain('********');
});

it('skips the steps a project has already taken', function (): void {
    $root = copyFixture('livewire');

    // A machine that has activated Flux before, so there is no key to store.
    expect(implode("\n", proSteps($root, new Pro)))->not->toContain('--auth');

    $manifest = json_decode((string) file_get_contents($root.'/composer.json'), true);
    $manifest['repositories'] = [['type' => 'composer', 'url' => Pro::REPOSITORY]];

    file_put_contents($root.'/composer.json', (string) json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

    $steps = implode("\n", proSteps($root, new Pro));

    expect($steps)->not->toContain('composer config')
        ->and($steps)->toContain('composer require livewire/flux-pro');
});

it('finds a licence Composer already holds, wherever it is kept', function (): void {
    $root = copyFixture('livewire');
    $home = $root.'/composer-home';

    mkdir($home);

    $restore = withComposerHome($home);

    $licence = (string) json_encode([
        'http-basic' => ['composer.fluxui.dev' => ['username' => 'dev@example.com', 'password' => 'flux-licence-key']],
    ]);

    try {
        expect(Pro::licensed($root))->toBeFalse();

        // Composer's own home, written by `flux:activate --global` or by hand.
        file_put_contents($home.'/auth.json', $licence);

        expect(Pro::licensed($root))->toBeTrue();

        unlink($home.'/auth.json');

        // And the project's own, which is where `composer config --auth` puts it.
        file_put_contents($root.'/auth.json', $licence);

        expect(Pro::licensed($root))->toBeTrue();
    } finally {
        $restore();
    }
});

it('stops offering to remove the @source line once Flux Pro is on the way in', function (): void {
    $project = detectFixture('livewire')->targeting(new FluxLibrary);
    $task = new RemoveFluxProSource;

    // The line points at the licensed stubs, so it is dead weight on the free
    // tier and correct the moment the paid one is in the plan.
    expect($task->appliesTo($project))->toBeTrue()
        ->and($task->appliesTo($project->upgrading(FluxLibrary::KEY)))->toBeFalse();
});

it('asks whether to add Flux Pro, and asks for a licence when Composer holds none', function (): void {
    $root = useKit('livewire');
    $home = $root.'/composer-home';

    mkdir($home);

    $restore = withComposerHome($home);

    try {
        $this->artisan('refit', ['--force' => true, '--dry-run' => true])
            ->expectsQuestion('Which component library should this project end up on?', 'flux')
            ->expectsQuestion('Add Flux Pro to this project?', true)
            ->expectsQuestion('Which email address is your Flux licence under?', 'dev@example.com')
            ->expectsQuestion('Your Flux Pro licence key', 'flux-licence-key')
            ->expectsQuestion('The kit ships Heroicons with a few Lucide icons vendored in. What would you like?', 'keep')
            ->expectsQuestion('Which layout should the signed-in pages use?', 'sidebar')
            ->expectsQuestion('Which layout should the login and registration pages use?', 'simple')
            ->expectsQuestion('Which tasks would you like to run?', [])
            ->expectsOutputToContain('composer require livewire/flux-pro')
            ->doesntExpectOutputToContain('flux-licence-key')
            ->assertSuccessful();
    } finally {
        $restore();
    }
});

it('leaves a project alone when the answer is no', function (): void {
    useKit('livewire');

    $this->artisan('refit', ['--force' => true, '--dry-run' => true])
        ->expectsQuestion('Which component library should this project end up on?', 'flux')
        ->expectsQuestion('Add Flux Pro to this project?', false)
        ->expectsQuestion('The kit ships Heroicons with a few Lucide icons vendored in. What would you like?', 'keep')
        ->expectsQuestion('Which layout should the signed-in pages use?', 'sidebar')
        ->expectsQuestion('Which layout should the login and registration pages use?', 'simple')
        ->expectsQuestion('Which tasks would you like to run?', ['remove-flux-pro-source'])
        ->doesntExpectOutputToContain('livewire/flux-pro')
        ->assertSuccessful();
});

it('takes the decision from --answers without prompting', function (): void {
    useKit('livewire');

    // `true` is "add it, the licence is already on this machine".
    $this->artisan('refit', [
        '--force' => true,
        '--dry-run' => true,
        '--answers' => json_encode(['flux-pro' => true, 'icons' => 'keep', 'tasks' => []]),
    ])
        ->expectsOutputToContain('composer require livewire/flux-pro')
        ->doesntExpectOutputToContain('--auth')
        ->assertSuccessful();

    // And a payload carrying the licence with it.
    $this->artisan('refit', [
        '--force' => true,
        '--dry-run' => true,
        '--answers' => json_encode([
            'flux-pro' => ['email' => 'dev@example.com', 'key' => 'flux-licence-key'],
            'icons' => 'keep',
            'tasks' => [],
        ]),
    ])
        ->expectsOutputToContain('composer config --auth')
        ->doesntExpectOutputToContain('flux-licence-key')
        ->assertSuccessful();

    // Nothing said, nothing added.
    $this->artisan('refit', [
        '--force' => true,
        '--dry-run' => true,
        '--answers' => json_encode(['icons' => 'keep', 'tasks' => ['remove-flux-pro-source']]),
    ])
        ->doesntExpectOutputToContain('livewire/flux-pro')
        ->assertSuccessful();
});
