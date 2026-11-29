<?php

declare(strict_types=1);

namespace Onelegstudios\Refit\Avatar;

use Onelegstudios\Refit\Project\ComponentStyle;
use Onelegstudios\Refit\Tasks\MoveComponentsOutOfPages;
use Onelegstudios\Refit\Tasks\ProfileImage;
use RuntimeException;

/**
 * The profile image uploader, written out as the files refit installs.
 *
 * A Livewire component of its own rather than a field bolted onto the kit's
 * profile form. The kit already draws that line itself — the account deletion is
 * `<livewire:settings.delete-user-form />` under the same page — and on this side
 * of it everything the upload needs stays in one file: the trait, the temporary
 * file, the validation, the disk write and the two toasts. Nothing has to be
 * threaded into a component the kit wrote and refit does not own.
 *
 * The markup and the PHP are two stubs rather than one, because the kit keeps a
 * Livewire component in one file or in two depending on the variation, and the
 * halves are identical either way:
 *
 *     single-file   resources/views/components/settings/⚡profile-image.blade.php
 *     class-based   app/Livewire/Settings/ProfileImage.php
 *                   resources/views/livewire/settings/profile-image.blade.php
 *
 * Both answer to `<livewire:settings.profile-image />`, so the one line the
 * profile page gains is the same line in every variation — and it is the name
 * the class-component kit uses for the same component, which is what
 * {@see MoveComponentsOutOfPages} argues every other settings component should
 * be called too.
 *
 * `components/` rather than `pages/settings/`, where the single-file kit keeps
 * the rest of them, because nothing routes to an uploader: the kit's own
 * `components/⚡team-switcher.blade.php` is the precedent, and it is where that
 * task would move this one anyway.
 *
 * The markup is written in Flux's components in both cases, because this lands
 * in the write stage and the migration that renames them runs later — so a
 * Sheaf run gets `<x-ui.avatar>` and `<x-ui.button>` out of the same stub,
 * through the same table that translates the rest of the kit.
 *
 * What a stub does not know is left as a token:
 *
 *     {logic}       the component's PHP, which is the same in both shapes
 *     {markup}      the component's Blade, likewise
 *     {class}       the Livewire class's name, for the kit that has one
 *     {disk}        the filesystem disk the images are stored on and served from
 *     {directory}   the folder on it
 *     {kilobytes}   the ceiling on an upload
 *     {column}      the column on `users` that holds the stored path
 *
 * @see ProfileImage
 */
final class Uploader
{
    /**
     * The component, as the tag that renders it and the name both kits file it
     * under.
     */
    public const string COMPONENT = 'settings.profile-image';

    /**
     * Its name as a file, which is the tag's last segment.
     */
    private const string NAME = 'profile-image';

    /**
     * Its name as a class, for the kit that keeps the PHP in one.
     */
    private const string CLASS_NAME = 'ProfileImage';

    /**
     * The prefix the installer puts on a single-file Livewire component, which
     * is what tells Livewire the file is one.
     */
    private const string SINGLE_FILE = '⚡';

    public function __construct(
        private readonly string $disk = ProfileImage::DISK,
        private readonly string $directory = ProfileImage::DIRECTORY,
        private readonly int $kilobytes = ProfileImage::KILOBYTES,
        private readonly string $stubDirectory = __DIR__.'/../../stubs/profile-image',
    ) {}

    /**
     * Every file the component is, as project-relative paths.
     *
     * @return array<string, string> path => contents
     */
    public function files(ComponentStyle $style): array
    {
        if ($style === ComponentStyle::SingleFile) {
            return [
                $this->singleFile() => $this->fill($this->stub('volt.blade.php.stub')),
            ];
        }

        return [
            $this->livewireClass() => $this->fill($this->stub('class.php.stub')),
            $this->view() => $this->fill($this->stub('markup.blade.php.stub')),
        ];
    }

    /**
     * The one file a single-file kit gets.
     */
    public function singleFile(): string
    {
        return 'resources/views/components/settings/'.self::SINGLE_FILE.self::NAME.'.blade.php';
    }

    public function livewireClass(): string
    {
        return 'app/Livewire/Settings/'.self::CLASS_NAME.'.php';
    }

    public function view(): string
    {
        return 'resources/views/livewire/settings/'.self::NAME.'.blade.php';
    }

    /**
     * The migration that gives `users` somewhere to keep the path.
     */
    public function migration(): string
    {
        return str_replace('{column}', ProfileImage::COLUMN, $this->stub('migration.php.stub'));
    }

    /**
     * One stub, with everything the run decides filled in.
     *
     * The two composing tokens are replaced first and the rest afterwards, so a
     * token inside the logic or the markup is filled wherever it was composed
     * into — the disk is named in the component's PHP and the ceiling only in
     * the rules, and neither stub has to know which wrapper it ended up in.
     */
    private function fill(string $stub): string
    {
        $composed = str_replace(
            ['{logic}', '{markup}'],
            [rtrim($this->stub('logic.php.stub'), "\n"), rtrim($this->stub('markup.blade.php.stub'), "\n")],
            $stub,
        );

        return str_replace(
            ['{class}', '{disk}', '{directory}', '{kilobytes}'],
            [self::CLASS_NAME, $this->disk, $this->directory, (string) $this->kilobytes],
            $composed,
        );
    }

    private function stub(string $name): string
    {
        $path = $this->stubDirectory.'/'.$name;
        $contents = @file_get_contents($path);

        if ($contents === false) {
            throw new RuntimeException("Unable to read the profile image stub at [{$path}].");
        }

        return $contents;
    }
}
