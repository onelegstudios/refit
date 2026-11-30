<?php

declare(strict_types=1);

namespace Onelegstudios\Refit\Plan\Actions;

use Onelegstudios\Refit\Plan\Report;
use Onelegstudios\Refit\Project\Project;

/**
 * Take the colour off Sheaf's icon, so whatever it sits in decides.
 *
 * Flux's icon drew in `currentColor` and let the view decide. Sheaf's
 * `x-ui.icon` colours itself at full specificity, which beats the class a caller
 * names: the two-factor QR glyph asks for `dark:text-accent-foreground` and gets
 * `neutral-300` instead, going white on white.
 *
 * The default comes off rather than being written to lose. A zero-specificity
 * rule would settle that tie but still beat plain inheritance, and inheritance
 * is how an icon inside a control gets its colour — a button colours its own
 * label and hands its icon nothing but a size.
 *
 * One of the three places refit edits Sheaf's own source, so a later
 * `sheaf:install` puts it back. It matches on the call rather than on a line.
 *
 * @see /docs/development/internals/component-mapping#a-colour-that-wins-a-tie-it-should-lose
 */
final class YieldIconColour extends BladeSweep
{
    /** How Sheaf colours its icon, at a specificity no caller can beat. */
    private const string OPAQUE = "\$attributes->class(['text-neutral-700 dark:text-neutral-300'])";

    /** The bag with no colour in it, which is the bag Flux's icon rendered. */
    private const string INHERITED = '$attributes';

    public function describe(): string
    {
        return 'colour the icons Sheaf paints over whatever they sit in';
    }

    protected function transform(string $source, string $path, Project $project, Report $report): string
    {
        return str_replace(self::OPAQUE, self::INHERITED, $source);
    }
}
