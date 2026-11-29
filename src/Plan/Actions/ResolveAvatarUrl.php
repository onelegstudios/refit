<?php

declare(strict_types=1);

namespace Onelegstudios\Refit\Plan\Actions;

use Onelegstudios\Refit\Contracts\Action;
use Onelegstudios\Refit\Plan\Report;
use Onelegstudios\Refit\Project\Project;
use Onelegstudios\Refit\Tasks\ProfileImage;
use RuntimeException;

/**
 * Teach the user model to turn its stored path into a URL.
 *
 * The column holds a path on a disk — `avatars/9f2…c1.jpg` — and every place
 * that draws the image needs a URL instead. Three of those places are in the
 * chrome and one is on the settings page, so the translation belongs on the
 * model rather than in each of them:
 *
 *     <flux:avatar :src="auth()->user()->avatarUrl()" />
 *
 * It is written as a method rather than an accessor to match the one the kit
 * already has. `initials()` is a plain method on the same model, read the same
 * way from the same four views, and a profile image is the same kind of thing:
 * something derived from the row for the chrome to draw. An `Attribute` cast
 * would read as `$user->avatar_url` and be the only one of its kind in the file.
 *
 * `Storage::disk()` rather than `asset('storage/'.…)`, naming the disk outright.
 * The URL is then whatever that disk is configured to serve from — a `public`
 * disk pointed at S3 or a CDN answers with its own host — and naming it is what
 * makes the method independent of `FILESYSTEM_DISK`, which a fresh Laravel
 * application leaves on `local`.
 *
 * Three edits, because a method is not enough on its own. The import is what
 * makes `Storage` resolve, and the `@property` line is what keeps the model
 * analysable: the kit documents every column in the class docblock, and a column
 * missing from it is an error the first time anybody runs PHPStan over their own
 * application.
 *
 * A model that already has the method is left alone, which is what makes a
 * second run harmless.
 *
 * @see ProfileImage
 */
final class ResolveAvatarUrl implements Action
{
    public const string MODEL = 'app/Models/User.php';

    /**
     * The facade the method reads the disk through.
     */
    private const string IMPORT = 'Illuminate\Support\Facades\Storage';

    public function __construct(
        private readonly string $disk = ProfileImage::DISK,
        private readonly string $stubDirectory = __DIR__.'/../../../stubs/profile-image',
    ) {}

    public function describe(): string
    {
        return sprintf('edit   %s — avatarUrl(), for the views that draw the image', self::MODEL);
    }

    /**
     * Does this model still need the method?
     *
     * Public so the task can ask before it offers itself, and so a second run
     * over a project refit has already done this to offers nothing.
     */
    public function missing(Project $project): bool
    {
        return $project->exists(self::MODEL)
            && ! str_contains($project->get(self::MODEL), 'function avatarUrl');
    }

    public function apply(Project $project, Report $report): void
    {
        if (! $project->exists(self::MODEL)) {
            $report->warn(sprintf('Skipped %s — refit found no user model to put avatarUrl() on.', self::MODEL));

            return;
        }

        if (! $this->missing($project)) {
            $report->note(sprintf('Left %s alone — it already has an avatarUrl().', self::MODEL));

            return;
        }

        $lines = explode("\n", $project->get(self::MODEL));
        $class = $this->classLine($lines);

        if ($class === null) {
            $report->warn(sprintf(
                'Skipped %s — refit could not find the class in it, so avatarUrl() was not added. '
                .'Add it by hand, or the views will call a method that is not there.',
                self::MODEL,
            ));

            return;
        }

        // Back to front, so each insertion leaves the earlier line numbers alone.
        $lines = $this->withMethod($lines, $report);
        $lines = $this->withProperty($lines, $class);
        $lines = $this->withImport($lines, $class);

        file_put_contents($project->path(self::MODEL), implode("\n", $lines));

        $report->changed(self::MODEL);
    }

    /**
     * The method itself, at the end of the class.
     *
     * The end rather than beside `initials()`, which is where it belongs by
     * meaning: the two kits declare their methods in opposite orders, a project
     * may have added its own since, and the closing brace is the one position
     * that is the same in all of them. Nothing about a method's place in a class
     * changes what it does, and Pint does not move them.
     *
     * @param  list<string>  $lines
     * @return list<string>
     */
    private function withMethod(array $lines, Report $report): array
    {
        for ($index = count($lines) - 1; $index >= 0; $index--) {
            if (trim($lines[$index]) !== '}') {
                continue;
            }

            return [
                ...array_slice($lines, 0, $index),
                '',
                ...explode("\n", rtrim($this->method(), "\n")),
                ...array_slice($lines, $index),
            ];
        }

        // Not reachable through a file PHP would parse: a class has to close.
        $report->warn(sprintf('Left %s alone — it has no closing brace to write avatarUrl() above.', self::MODEL));

        return $lines;
    }

    /**
     * The new column, in the docblock where the kit documents the others.
     *
     * Ahead of `$created_at` where the docblock has one, which is where the
     * WorkOS variations of this same kit list their own `avatar`: the timestamps
     * are the end of a `users` table by convention, and a column added after
     * them reads as an afterthought. Otherwise after the last `@property` line.
     * A docblock with none is left alone — the model has been rewritten into
     * something this is not describing.
     *
     * @param  list<string>  $lines
     * @return list<string>
     */
    private function withProperty(array $lines, int $class): array
    {
        $at = null;

        foreach (array_slice($lines, 0, $class) as $index => $line) {
            if (preg_match('/^\s*\*\s*@property\b/', $line) !== 1) {
                continue;
            }

            if (str_contains($line, '$created_at')) {
                $at = $index;

                break;
            }

            $at = $index + 1;
        }

        if ($at === null) {
            return $lines;
        }

        return [
            ...array_slice($lines, 0, $at),
            sprintf(' * @property string|null $%s', ProfileImage::COLUMN),
            ...array_slice($lines, $at),
        ];
    }

    /**
     * The import, in its alphabetical place among the others.
     *
     * Pint sorts them anyway, and refit runs Pint — but only where the project
     * has it installed, so the line is put where it belongs rather than left for
     * a formatter that may not run.
     *
     * @param  list<string>  $lines
     * @return list<string>
     */
    private function withImport(array $lines, int $class): array
    {
        $import = 'use '.self::IMPORT.';';
        $imports = [];

        foreach (array_slice($lines, 0, $class) as $index => $line) {
            if (preg_match('/^use\s+([^;]+);$/', $line, $matches) === 1) {
                $imports[$index] = $matches[1];
            }
        }

        if ($imports === [] || in_array(self::IMPORT, $imports, true)) {
            return $lines;
        }

        $at = array_key_last($imports) + 1;

        foreach ($imports as $index => $name) {
            if (strcmp($name, self::IMPORT) > 0) {
                $at = $index;

                break;
            }
        }

        return [
            ...array_slice($lines, 0, $at),
            $import,
            ...array_slice($lines, $at),
        ];
    }

    /**
     * Where the class is declared, which is what every other edit is read
     * against: the docblock and the imports are above it, the closing brace
     * below.
     *
     * @param  list<string>  $lines
     */
    private function classLine(array $lines): ?int
    {
        foreach ($lines as $index => $line) {
            if (preg_match('/^(?:final\s+|abstract\s+)?class\s+\w+/', $line) === 1) {
                return $index;
            }
        }

        return null;
    }

    private function method(): string
    {
        $path = $this->stubDirectory.'/avatar-url.php.stub';
        $contents = @file_get_contents($path);

        if ($contents === false) {
            throw new RuntimeException("Unable to read the profile image stub at [{$path}].");
        }

        return str_replace('{disk}', $this->disk, $contents);
    }
}
