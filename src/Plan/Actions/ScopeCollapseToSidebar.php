<?php

declare(strict_types=1);

namespace Onelegstudios\Refit\Plan\Actions;

use Onelegstudios\Refit\Plan\Report;
use Onelegstudios\Refit\Project\Project;

/**
 * Keep Sheaf's collapsed-sidebar rules inside the sidebar.
 *
 * Sheaf writes "when the sidebar is collapsed" as
 * `[:has([data-collapsed]_&)_&]:`, which Tailwind compiles to
 *
 *     :has([data-collapsed] .the-class) .the-class { … }
 *
 * Neither half asks about the element being styled, so any ancestor may answer
 * the `:has()` and one navlist item under the collapsed layout answers for the
 * whole document.
 *
 * The settings pages are where that lands: their sub-navigation is a navlist
 * too, out in the main column, so collapsing the sidebar leaves three rows of
 * nothing.
 *
 * So the variant is re-keyed to `[[data-collapsed]_[data-slot=sidebar]_&]:`,
 * which asks about the element instead of about the page. Sheaf's opposite
 * spelling is left alone: a descendant combinator needs only one ancestor to
 * match, so that rule is already on wherever it is written.
 *
 * One of the three places refit edits Sheaf's own source, so a later
 * `sheaf:install` puts it back. It matches on the variant rather than on a line.
 *
 * @see /docs/development/internals/component-mapping#a-collapse-the-whole-page-answers-for
 */
final class ScopeCollapseToSidebar extends BladeSweep
{
    /** Sheaf's own spelling: a question every element on the page answers yes to. */
    private const string LEAKED = '[:has([data-collapsed]_&)_&]:';

    public function describe(): string
    {
        return 'scope  Sheaf\'s collapse rules to the sidebar they are about';
    }

    protected function transform(string $source, string $path, Project $project, Report $report): string
    {
        return str_replace(self::LEAKED, FollowSidebarCollapse::SHEAF, $source);
    }
}
