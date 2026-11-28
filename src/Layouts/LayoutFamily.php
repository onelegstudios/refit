<?php

declare(strict_types=1);

namespace Onelegstudios\Refit\Layouts;

use Onelegstudios\Refit\Project\Project;
use Onelegstudios\Refit\Tasks\FlattenLayouts;
use Onelegstudios\Refit\Tasks\KeepOneLayout;

/**
 * One of the kit's layout families, and where its files are.
 *
 * Every Livewire starter kit ships two shells built the same way: a delegating
 * layout at `layouts/<family>.blade.php` renders exactly one of the variants
 * sitting in `layouts/<family>/`, and every view names the delegating layout.
 *
 *     resources/views/layouts/
 *     ├── app.blade.php          ← renders <x-layouts::app.sidebar>
 *     ├── app/
 *     │   ├── header.blade.php
 *     │   └── sidebar.blade.php
 *     ├── auth.blade.php         ← renders <x-layouts::auth.simple>
 *     └── auth/
 *         ├── card.blade.php
 *         ├── simple.blade.php
 *         └── split.blade.php
 *
 * So "which layout does this application use" is one line in one file, and three
 * different parts of refit need to read it: the question {@see LayoutChoice} puts
 * to the user, the deletions {@see KeepOneLayout} plans, and the fold
 * {@see FlattenLayouts} performs. This is that reading, in one place.
 *
 * It holds no state of its own beyond the family's name — a family is a shape on
 * disk, so every method takes the project it is reading.
 */
final class LayoutFamily
{
    /** Where the kit keeps its layouts. */
    public const string DIRECTORY = 'resources/views/layouts';

    /**
     * The families every variation of the kit ships, in the order they are asked
     * about: the shell behind the login first, because it is the one most of the
     * application renders.
     *
     * @var list<string>
     */
    public const array FAMILIES = ['app', 'auth'];

    public function __construct(public readonly string $name) {}

    /**
     * @param  list<string>  $names
     * @return list<self>
     */
    public static function all(array $names = self::FAMILIES): array
    {
        return array_map(static fn (string $name): self => new self($name), $names);
    }

    /**
     * The layout every view names, which renders one variant and nothing else.
     */
    public function delegate(): string
    {
        return sprintf('%s/%s.blade.php', self::DIRECTORY, $this->name);
    }

    /**
     * The folder holding this family's variants.
     */
    public function directory(): string
    {
        return sprintf('%s/%s', self::DIRECTORY, $this->name);
    }

    public function variant(string $name): string
    {
        return sprintf('%s/%s.blade.php', $this->directory(), $name);
    }

    /**
     * The component tag a variant answers to.
     */
    public function component(string $name): string
    {
        return sprintf('x-layouts::%s.%s', $this->name, $name);
    }

    /**
     * The variants in the folder, by name, in name order.
     *
     * @return list<string>
     */
    public function variants(Project $project): array
    {
        $matches = glob($project->path($this->directory()).'/*.blade.php');

        if ($matches === false) {
            return [];
        }

        sort($matches);

        return array_map(static fn (string $path): string => basename($path, '.blade.php'), $matches);
    }

    /**
     * The variant the delegating layout names, whether or not it is still a file.
     *
     * Null when there is no delegating layout, or when it renders something this
     * cannot read as one of the family's variants — a project that has already
     * been restructured by hand, or by an earlier refit run.
     */
    public function rendered(Project $project): ?string
    {
        if (! $project->exists($this->delegate())) {
            return null;
        }

        $pattern = sprintf('/<x-layouts::%s\.([a-z0-9-]+)/', preg_quote($this->name, '/'));

        if (preg_match($pattern, $project->get($this->delegate()), $matches) !== 1) {
            return null;
        }

        return $matches[1];
    }
}
