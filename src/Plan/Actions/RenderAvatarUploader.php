<?php

declare(strict_types=1);

namespace Onelegstudios\Refit\Plan\Actions;

use Onelegstudios\Refit\Avatar\Uploader;
use Onelegstudios\Refit\Plan\Report;
use Onelegstudios\Refit\Project\Project;
use Onelegstudios\Refit\Tasks\ProfileImage;

/**
 * Put the uploader on the profile settings page.
 *
 * A component nothing renders is a file, not a feature, so the task that writes
 * one puts it on screen as well — and there is only one page it could go on. The
 * profile settings page is where the kit already keeps what a person can change
 * about themselves, and it is the page the user menu's "Settings" row opens.
 *
 * Swept over the tree rather than aimed at a path, because where that page lives
 * differs between variations and refit's own tasks move it again: it is
 * `resources/views/pages/settings/⚡profile.blade.php` on four of the five and
 * `resources/views/livewire/settings/profile.blade.php` on the fifth. The form's
 * own `wire:submit="updateProfileInformation"` is what identifies it instead —
 * the one line every variation's profile view has and no other view does.
 *
 * The uploader goes above the form, because a profile reads top to bottom and
 * the image is the first thing on it. Everything the kit writes below stays
 * where it was.
 *
 * The page's subheading is rewritten in the same pass. "Update your name and
 * email address" is a promise about what the page holds, and the page now holds
 * a third thing — a line that lists two of the three is worse than no line,
 * and it is the kit's own sentence rather than one refit invented, so it is
 * refit's to keep true.
 *
 * A view that already renders the uploader is left alone, which is what makes a
 * second run harmless: refit's changes are one-way, but this one reads its own
 * result.
 *
 * @see ProfileImage
 */
final class RenderAvatarUploader extends BladeSweep
{
    /**
     * The form the kit's profile page posts to itself, and so what makes a view
     * the profile view.
     */
    public const string MARKER = 'wire:submit="updateProfileInformation"';

    /**
     * What the page said it was for, and what it is for now.
     *
     * Matched as the whole attribute rather than the sentence alone, so this
     * only ever rewrites a subheading — the same words in a heading, a title or
     * a translation file are somebody else's.
     */
    private const string PROMISED = ':subheading="__(\'Update your name and email address\')"';

    private const string PROMISES = ':subheading="__(\'Update your name, email address and profile image\')"';

    private bool $placed = false;

    /**
     * @param  string  $component  the Livewire component to render, as the tag names it
     */
    public function __construct(private readonly string $component = Uploader::COMPONENT) {}

    public function describe(): string
    {
        return sprintf('edit   the profile settings page — <livewire:%s /> above the form', $this->component);
    }

    /**
     * Is this source the profile page, with nowhere for an uploader yet?
     *
     * Public so the task can ask whether it has anywhere to put one before it
     * offers itself.
     */
    public function anchors(string $source): bool
    {
        return str_contains($source, self::MARKER)
            && ! str_contains($source, '<livewire:'.$this->component);
    }

    protected function transform(string $source, string $path, Project $project, Report $report): string
    {
        if ($this->placed || ! $this->anchors($source)) {
            return $source;
        }

        $marker = strpos($source, self::MARKER);

        if ($marker === false) {
            return $source;
        }

        $form = strrpos(substr($source, 0, $marker), '<form');

        if ($form === false) {
            $report->warn(sprintf(
                'Left %s alone — it submits the profile form but has no form tag to put the uploader above.',
                $path,
            ));

            return $source;
        }

        $indent = $this->indent($source, $form);
        $this->placed = true;

        $report->note(sprintf(
            'Added the profile image uploader to %s. Choosing an image stores it straight away; '
            .'"Remove" puts the initials back.',
            $path,
        ));

        return str_replace(
            self::PROMISED,
            self::PROMISES,
            substr_replace(
                $source,
                sprintf("%s<livewire:%s />\n\n", $indent, $this->component),
                $form - strlen($indent),
                0,
            ),
        );
    }

    /**
     * A sweep that found no profile page has nothing to say for itself here —
     * the task only plans this once it has seen one, so a tree without one means
     * something moved it out from under the plan.
     */
    protected function finish(Report $report): void
    {
        if (! $this->placed) {
            $report->warn(sprintf(
                'Could not find the profile settings page, so the uploader is not rendered anywhere. '
                .'Write <livewire:%s /> into it yourself — the component is installed.',
                $this->component,
            ));
        }
    }
}
