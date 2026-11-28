<?php

declare(strict_types=1);

namespace Onelegstudios\Refit\Tasks;

use Onelegstudios\Refit\Avatar\Uploader;
use Onelegstudios\Refit\Contracts\Asks;
use Onelegstudios\Refit\Contracts\Task;
use Onelegstudios\Refit\Plan\Actions\RenderAvatarUploader;
use Onelegstudios\Refit\Plan\Actions\ResolveAvatarUrl;
use Onelegstudios\Refit\Plan\Actions\RunProcess;
use Onelegstudios\Refit\Plan\Actions\ShowAvatarInChrome;
use Onelegstudios\Refit\Plan\Actions\WriteFile;
use Onelegstudios\Refit\Plan\Plan;
use Onelegstudios\Refit\Plan\Report;
use Onelegstudios\Refit\Plan\Stage;
use Onelegstudios\Refit\Project\Feature;
use Onelegstudios\Refit\Project\Project;
use Onelegstudios\Refit\Questions\Answers;
use Onelegstudios\Refit\Questions\Question;

/**
 * Let the user upload a profile image, and keep it.
 *
 * The kit draws the signed-in user half a dozen times — the sidebar footer, the
 * menu that opens from it, the mobile header, the row inside that — and every
 * one of them is two letters on a tinted square. `initials()` is on the model,
 * `flux:avatar` is in the chrome, and there is no column, no uploader and no
 * disk behind any of it. Everything is in place for a photograph except the
 * photograph.
 *
 * So this is the rest of it, in four parts:
 *
 * - a migration adding a nullable `{@see COLUMN}` to `users`, which holds the
 *   stored path rather than a URL;
 * - `avatarUrl()` on the user model, which is what turns that path into
 *   something a view can draw — {@see ResolveAvatarUrl};
 * - a Livewire component that uploads, replaces and removes it, rendered on the
 *   profile settings page — {@see Uploader} and {@see RenderAvatarUploader};
 * - `php artisan storage:link`, without which the `{@see DISK}` disk serves
 *   nothing.
 *
 * The one question is the chrome, because both answers are true of the project.
 * An image in the user menu is what most applications do and what somebody who
 * has just uploaded one expects to see. Initials in the user menu is also a
 * decision people make on purpose: a column of avatars in a 36px sidebar row is
 * busier than a column of initials, and a half-filled users table is a mix of
 * the two in the same place. Refit cannot read which of those a project wants
 * off disk, so it asks — see {@see ShowAvatarInChrome} for what the answer does.
 *
 * The settings page shows the image either way. That is the page the upload is
 * on, and a control that does not show you what you just chose is not a control.
 *
 * Nothing is offered on the WorkOS variations. Those kits already have an
 * `avatar` column, filled from AuthKit on every sign-in: the image belongs to
 * the identity provider, the application only mirrors it, and an uploader over
 * the top of that would be writing into a column WorkOS overwrites the next time
 * you log in. The same reasoning covers any project that has an `avatar` of its
 * own already — refit adds the column or leaves the feature alone, it does not
 * guess at what somebody else's column is for.
 *
 * The migration is written, not run. Everything else here is a file, and running
 * `migrate` is the one step that touches a database rather than a checkout, so
 * it is named in the report and left to you.
 */
final class ProfileImage implements Asks, Task
{
    /**
     * The column on `users` that holds the stored path.
     *
     * `avatar` because that is what the WorkOS variations of this same kit call
     * it, what Flux calls the prop that draws it, and what the model method
     * beside `initials()` is named after. The value is a path on a disk —
     * `avatars/9f2…c1.jpg` — and never a URL, so moving the application behind a
     * CDN is a change to the disk's configuration and nothing else.
     */
    public const string COLUMN = 'avatar';

    /**
     * The filesystem disk the images are stored on and served from.
     *
     * Named outright wherever it is used rather than left to `FILESYSTEM_DISK`,
     * which a fresh Laravel application leaves on `local` — a disk with no URL
     * and nothing in `public/`. Pointing the `public` disk at S3 or a CDN later
     * is a change in `config/filesystems.php` that every one of these files
     * picks up for free.
     */
    public const string DISK = 'public';

    /**
     * The folder on it.
     */
    public const string DIRECTORY = 'avatars';

    /**
     * The ceiling on an upload, in kilobytes, which is the unit Laravel's `max`
     * rule counts a file in. Two megabytes: more than a profile image needs at
     * any sensible resolution, and comfortably under PHP's own 2M default for
     * `upload_max_filesize`, so the rule is what rejects a large file rather
     * than the web server.
     */
    public const int KILOBYTES = 2048;

    /**
     * What the user menu does about the image.
     */
    public const string IMAGE = 'image';

    public const string INITIALS = 'initials';

    /**
     * The symlink `storage:link` makes, which is how the `public` disk is served.
     */
    private const string LINK = 'public/storage';

    /**
     * Where the kit keeps its migrations.
     */
    private const string MIGRATIONS = 'database/migrations';

    /**
     * @param  string  $chrome  what the user menu shows — {@see IMAGE} or {@see INITIALS}
     * @param  string|null  $timestamp  the migration's prefix, or null for the moment the plan is built
     */
    public function __construct(
        private readonly string $chrome = self::IMAGE,
        private readonly ?string $timestamp = null,
        private readonly Uploader $uploader = new Uploader,
    ) {}

    public function key(): string
    {
        return 'profile-image';
    }

    public function group(): TaskGroup
    {
        return TaskGroup::Structure;
    }

    public function label(): string
    {
        return 'Let the user upload a profile image';
    }

    public function hint(): string
    {
        return 'Adds the column, an uploader on the profile settings page, and the image in the user menu';
    }

    public function appliesTo(Project $project): bool
    {
        if ($project->has(Feature::WorkOs) || $this->claimed($project)) {
            return false;
        }

        if (! (new ResolveAvatarUrl)->missing($project) || $project->exists($this->uploader->singleFile())) {
            return false;
        }

        return $this->profilePage($project) !== null;
    }

    /**
     * @return list<Question>
     */
    public function questions(Project $project): array
    {
        if (! $this->showsInitials($project)) {
            // Nothing to ask about: a chrome that names no initials has nothing
            // for the answer to swap, and the uploader works either way.
            return [];
        }

        return [new Question(
            key: 'chrome',
            label: 'And the user menu, which shows your initials today?',
            options: [
                self::IMAGE => 'Show the image there too — the initials stay the fallback for anyone without one',
                self::INITIALS => 'Leave the initials — the image shows on the settings page only',
            ],
            default: self::IMAGE,
            hint: 'Either way the settings page shows what you uploaded.',
        )];
    }

    public function answered(Answers $answers): Task
    {
        return new self($answers->get('chrome'), $this->timestamp, $this->uploader);
    }

    public function contribute(Plan $plan, Project $project, Report $report): void
    {
        $migration = $this->migration();

        $plan->add(Stage::Write, new WriteFile(
            $migration,
            $this->uploader->migration(),
            sprintf('write  %s (a nullable %s on users)', $migration, self::COLUMN),
        ));

        foreach ($this->uploader->files($project->componentStyle) as $path => $contents) {
            $plan->add(Stage::Write, new WriteFile(
                $path,
                $contents,
                sprintf('write  %s', $path),
            ));
        }

        $plan->add(Stage::Write, new ResolveAvatarUrl);

        // In the reconcile stage, because the profile page is not settled before
        // it: the settings components move out of `pages/` in the move stage, and
        // the sweep has to read the tree that move left behind.
        $plan->add(Stage::Reconcile, new RenderAvatarUploader);

        if ($this->chrome === self::IMAGE) {
            // Behind the library migration in the same stage, which is what lets
            // one table of tag names cover both libraries: by the time this runs,
            // a Sheaf run has already renamed the chrome's tags.
            $plan->add(Stage::Reconcile, new ShowAvatarInChrome);
        }

        if (! $project->exists(self::LINK)) {
            $plan->add(Stage::Finish, new RunProcess(
                ['php', 'artisan', 'storage:link'],
                sprintf('Linking the %s disk into %s', self::DISK, self::LINK),
            ));
        }

        $report->note(sprintf(
            'The profile image is installed. Run `php artisan migrate` to add the %s column — '
            .'refit wrote the migration but does not touch your database. %s',
            self::COLUMN,
            $this->chrome === self::IMAGE
                ? 'The user menu shows the image, and the initials for anyone without one.'
                : 'The user menu keeps its initials; the image shows on the settings page.',
        ));
    }

    /**
     * Does something already own an `avatar` on this project?
     *
     * Read off the migrations rather than the database, because refit runs
     * against a checkout and a checkout has no rows: a column the application
     * declares is a column somebody has a use for, and adding a second
     * declaration of it would fail the next `migrate` rather than this run.
     */
    private function claimed(Project $project): bool
    {
        foreach ((array) glob($project->path(self::MIGRATIONS).'/*.php') as $file) {
            if (str_contains($project->get(self::MIGRATIONS.'/'.basename((string) $file)), "'".self::COLUMN."'")) {
                return true;
            }
        }

        return false;
    }

    /**
     * The profile settings page, or null where this kit has none for the
     * uploader to go on.
     */
    private function profilePage(Project $project): ?string
    {
        $action = new RenderAvatarUploader;

        foreach ($project->blades() as $path) {
            if ($action->anchors($project->get($path))) {
                return $path;
            }
        }

        return null;
    }

    /**
     * Is there anything in this project's chrome drawing the user's initials?
     */
    private function showsInitials(Project $project): bool
    {
        $action = new ShowAvatarInChrome;

        foreach ($project->blades() as $path) {
            if ($action->draws($project->get($path))) {
                return true;
            }
        }

        return false;
    }

    /**
     * Where the migration lands.
     *
     * Prefixed with the moment the plan was built, the way `make:migration`
     * prefixes one, so it sorts after everything the kit shipped.
     */
    private function migration(): string
    {
        return sprintf(
            '%s/%s_add_%s_to_users_table.php',
            self::MIGRATIONS,
            $this->timestamp ?? date('Y_m_d_His'),
            self::COLUMN,
        );
    }
}
