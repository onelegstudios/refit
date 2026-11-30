<?php

declare(strict_types=1);

namespace Onelegstudios\Refit\Plan\Actions;

use Onelegstudios\Refit\Plan\Report;
use Onelegstudios\Refit\Project\Project;

/**
 * Give a nav item's icon back the size a second escape takes off it.
 *
 * Sheaf's `navlist.item` and `navbar.item` size their icon with a variant
 * written to lose, so a caller's own `icon:class` beats it without `!`. Both
 * components add it the same way, and it is the way that breaks it:
 *
 *     :attributes="$iconAttributes->class('[:where(&)]:size-5')"
 *
 * `class()` is `merge()`, which HTML-escapes what it is given. That is correct
 * once, and the class is written into the DOM twice: `x-ui.icon` hands the bag
 * back out through `<x-dynamic-component>`, which escapes it again. The class
 * lands naming no rule Tailwind wrote.
 *
 * Heroicons hid that, drawing every glyph at `width="24" height="24"`. Phosphor
 * ships a `viewBox` and no dimensions, so with the class gone an `<svg>` with
 * auto width in the item's flex row lays out at zero: labels, their gutter, and
 * no icons at all.
 *
 * `merge()` takes an `$escape` argument, so the fix is to add the variant
 * without the escape that is one too many. The `:where()` survives, which is the
 * point of it.
 *
 * One of the three places refit edits Sheaf's own source, so a later
 * `sheaf:install` puts it back. It matches on the call rather than on a line.
 *
 * @see /docs/development/internals/component-mapping#a-class-escaped-twice-is-not-a-class
 */
final class SizeNavItemIcons extends BladeSweep
{
    /** How Sheaf adds the size, and the `class()` that escapes it a first time. */
    private const string ESCAPED = "\$iconAttributes->class('[:where(&)]:size-5')";

    /** The same class, added without the escape the dynamic component will apply. */
    private const string RAW = "\$iconAttributes->merge(['class' => '[:where(&)]:size-5'], escape: false)";

    public function describe(): string
    {
        return 'size   the nav item icons Sheaf escapes out of existence';
    }

    protected function transform(string $source, string $path, Project $project, Report $report): string
    {
        return str_replace(self::ESCAPED, self::RAW, $source);
    }
}
