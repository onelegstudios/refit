<?php

declare(strict_types=1);

namespace Onelegstudios\Refit\Libraries\Flux;

use Onelegstudios\Refit\Libraries\FluxLibrary;
use Onelegstudios\Refit\Plan\Actions\RunProcess;
use Onelegstudios\Refit\Plan\Plan;
use Onelegstudios\Refit\Plan\Stage;
use Onelegstudios\Refit\Project\Project;
use Onelegstudios\Refit\Support\Composer;

/**
 * Flux's paid tier, as something a run can add.
 *
 * Flux Pro is a licensed package in a private Composer repository, so it is
 * never part of what `laravel new` installs: a project that wants it adds the
 * repository, puts a licence in `auth.json`, and requires the package. Flux
 * ships `flux:activate` to do those three things, and refit asks the same two
 * questions and runs the same three commands rather than shelling out to it —
 * that command prompts and then hands its own terminal to Composer, and every
 * step of a refit run has to be a line in the plan you agree to first.
 *
 * The licence key is the one value refit handles that must not be written down.
 * It is read with a hidden prompt, passed to `composer config` as an argument,
 * and redacted everywhere the command is described — refit prints the plan,
 * echoes each action as it runs, and writes its warnings to a file.
 */
final class Pro
{
    /** Flux's own Composer repository, where the licensed package lives. */
    public const string REPOSITORY = 'https://composer.fluxui.dev';

    /** What the repository is called in `composer.json`, as `flux:activate` names it. */
    private const string REPOSITORY_NAME = 'flux-pro';

    /** The host a licence is keyed by in `auth.json`, under `http-basic`. */
    private const string HOST = 'composer.fluxui.dev';

    public function __construct(
        public readonly string $email = '',
        public readonly string $key = '',
    ) {}

    /**
     * Is the paid tier worth offering to this project at all?
     *
     * Only to a project staying on Flux, and only while it does not have it.
     * Offering a licence for a library the run is about to remove would be
     * selling somebody a part for the car they are scrapping.
     */
    public static function offered(Project $project): bool
    {
        return $project->targets(FluxLibrary::KEY)
            && ! (new Composer($project->root))->has(FluxLibrary::PRO_PACKAGE);
    }

    /**
     * Does Composer already hold a licence for Flux's repository?
     *
     * So that somebody who has activated Flux before — here or anywhere else on
     * the machine — is not asked for a key they have already stored. Only the
     * presence of the host is read; the credentials themselves are nobody's
     * business, refit's included.
     *
     * The three places Composer itself looks, in its own order: the environment,
     * the project, and the Composer home directory. `COMPOSER_HOME` replaces the
     * last of those rather than adding to it, which is what makes an empty one a
     * way to test the unlicensed path.
     */
    public static function licensed(string $root): bool
    {
        foreach (self::credentials($root) as $json) {
            $decoded = json_decode($json, true);
            $basic = is_array($decoded) ? $decoded['http-basic'] ?? null : null;

            if (is_array($basic) && array_key_exists(self::HOST, $basic)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Everything this project needs before `livewire/flux-pro` can resolve.
     *
     * Each step is skipped once it has been taken, the way Sheaf's install is, so
     * this is as happy on a project that activated Flux a year ago as on one that
     * has never heard of the repository.
     *
     * None of it is `required`: nothing else in the plan rewrites a view onto a
     * Pro component, so a mistyped licence should cost you the upgrade rather
     * than the run. The failure is reported with the command to run by hand.
     */
    public function contribute(Plan $plan, Project $project): void
    {
        if ($this->key !== '') {
            $plan->add(Stage::Dependencies, new RunProcess(
                ['composer', 'config', '--auth', 'http-basic.'.self::HOST, $this->email, $this->key],
                'Storing your Flux licence in auth.json',
                secrets: [$this->key],
            ));
        }

        if (! (new Composer($project->root))->hasRepository(self::REPOSITORY)) {
            $plan->add(Stage::Dependencies, new RunProcess(
                ['composer', 'config', 'repositories.'.self::REPOSITORY_NAME, 'composer', self::REPOSITORY],
                'Adding Flux\'s Composer repository',
            ));
        }

        $plan->add(Stage::Dependencies, new RunProcess(
            ['composer', 'require', FluxLibrary::PRO_PACKAGE, '--no-interaction'],
            'Installing Flux Pro',
            timeout: 600,
        ));
    }

    /**
     * The contents of every place Composer reads credentials from.
     *
     * @return list<string>
     */
    private static function credentials(string $root): array
    {
        $found = [];
        $environment = getenv('COMPOSER_AUTH');

        if (is_string($environment) && $environment !== '') {
            $found[] = $environment;
        }

        foreach ([$root.'/auth.json', ...self::homes()] as $path) {
            $contents = @file_get_contents($path);

            if ($contents !== false) {
                $found[] = $contents;
            }
        }

        return $found;
    }

    /**
     * Where Composer keeps its own `auth.json`, by platform convention.
     *
     * @return list<string>
     */
    private static function homes(): array
    {
        $home = getenv('COMPOSER_HOME');

        if (is_string($home) && $home !== '') {
            return [$home.'/auth.json'];
        }

        $paths = [];
        $unix = getenv('HOME');

        if (is_string($unix) && $unix !== '') {
            $paths[] = $unix.'/.composer/auth.json';
            $paths[] = $unix.'/.config/composer/auth.json';
        }

        $windows = getenv('APPDATA');

        if (is_string($windows) && $windows !== '') {
            $paths[] = $windows.'/Composer/auth.json';
        }

        return $paths;
    }
}
