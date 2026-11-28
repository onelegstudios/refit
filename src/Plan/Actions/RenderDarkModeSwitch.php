<?php

declare(strict_types=1);

namespace Onelegstudios\Refit\Plan\Actions;

use Onelegstudios\Refit\Appearance\SwitchVariant;
use Onelegstudios\Refit\Plan\Report;
use Onelegstudios\Refit\Project\Project;
use Onelegstudios\Refit\Tasks\DarkModeSwitch;

/**
 * Put the dark mode switch in the shell, beside the user menu.
 *
 * A component nothing renders is a file, not a feature, so the task that writes
 * one puts it on screen as well. Where is not a path: the kit ships two app
 * shells, `install:features` deletes neither, refit's own layout tasks flatten
 * and delete them, and a Sheaf run rewrites both from stubs. What survives all of
 * that is the user menu — every app layout in every variation renders one, and it
 * is the one row in the chrome that is already about the person reading rather
 * than about the application.
 *
 * So the menu is the anchor, and the switch goes directly above it: the foot of
 * the sidebar in the sidebar shell, the right-hand end of the bar in the header
 * one. Both are where a reader looks for the control that changes how the page
 * looks, and in the sidebar shell it is inside the panel the mobile toggle opens,
 * so the switch is reachable at every width without being placed twice.
 *
 * Which shape goes there is decided by which of the two it turned out to be,
 * because the two places are not the same place. A sidebar is a column with a
 * row's worth of width going spare, so it gets the segmented control — all three
 * appearances visible, spanning the column like every other row in it. A header
 * is a bar with other people's icons already in it, so it gets the cycling
 * button, which is one icon wide and still reaches all three. Neither is the
 * component's own default; both are written as the prop the component reads, so
 * the file says plainly which shape each shell is wearing and swapping one for
 * another is a word in a layout.
 *
 * What encloses the menu is what decides it, rather than the file it is in. The
 * layouts move: `install:features` deletes one of the two, "Flatten the layout
 * folders" renames what is left, and a Sheaf run writes both from stubs under
 * other tag names. A user menu inside a sidebar is a sidebar either way, and
 * {@see container()} is that reading — the nearest of the two containers still
 * open where the menu is written, in whatever namespace the library spells it.
 *
 * The anchor is matched through whatever namespace it is wearing, because
 * "Group components into folders" turns `<x-desktop-user-menu />` into
 * `<x-layout.desktop-user-menu />`. That task's own rename pass runs after this
 * one — the task order in `config/refit.php` is what decides it — so the switch
 * is written as the bare `<x-dark-mode-switch />` here and renamed along with
 * every other reference when the folders move.
 *
 * A view that already renders the switch is left alone, which is what makes a
 * second run harmless: refit's changes are one-way, but this one reads its own
 * result.
 *
 * @see DarkModeSwitch
 */
final class RenderDarkModeSwitch extends BladeSweep
{
    /**
     * What each shell gets: the shape, and what it is asked to look like there.
     *
     * The sidebar's control is given the width of the column it sits in, which
     * is how every row above it is drawn — a navlist item, the user menu, the
     * team switcher. Three segments across a sidebar is also the one place the
     * shape has room to be read rather than guessed at.
     *
     * The header's is given nothing: a bar lays its contents out beside each
     * other, and a control that filled it would push the user menu off the end.
     *
     * @var array<string, array{string, string}>
     */
    public const array PLACEMENTS = [
        'sidebar' => [SwitchVariant::Segmented->value, 'w-full'],
        'header' => [SwitchVariant::Cycle->value, ''],
    ];

    private int $placed = 0;

    /**
     * @param  string  $component  the component to render, as a bare name
     * @param  string  $anchor  the component to render it above, as a bare name
     * @param  array<string, array{string, string}>  $placements  container => the shape it gets and the classes it wears
     */
    public function __construct(
        private readonly string $component = DarkModeSwitch::COMPONENT,
        private readonly string $anchor = DarkModeSwitch::ANCHOR,
        private readonly array $placements = self::PLACEMENTS,
    ) {}

    public function describe(): string
    {
        return sprintf('edit   the app layouts — <x-%s /> above the user menu', $this->component);
    }

    /**
     * Where this source renders the anchor, which is where a switch would go.
     *
     * Public so the task can ask whether it has anywhere to put one before it
     * offers itself.
     *
     * @return list<int>
     */
    public function anchors(string $source): array
    {
        if (str_contains($source, $this->component)) {
            return [];
        }

        $pattern = sprintf('/<x-(?:[A-Za-z0-9_.-]+\.)?%s\b/', preg_quote($this->anchor, '/'));

        if (preg_match_all($pattern, $source, $matches, PREG_OFFSET_CAPTURE) === 0) {
            return [];
        }

        return array_map(static fn (array $match): int => (int) $match[1], $matches[0]);
    }

    protected function transform(string $source, string $path, Project $project, Report $report): string
    {
        $anchors = $this->anchors($source);

        // Back to front, so an earlier insertion does not move the offset of a
        // later one — the same reason every edit in refit runs in that order.
        foreach (array_reverse($anchors) as $offset) {
            $source = $this->insert($source, $offset, $this->container($source, $offset));
            $this->placed++;
        }

        return $source;
    }

    protected function finish(Report $report): void
    {
        if ($this->placed === 0) {
            $report->warn(sprintf(
                'Could not find the user menu, so nothing renders the dark mode switch yet. '
                .'Write <x-%s /> into your layout — the component itself is installed.',
                $this->component,
            ));
        }

        $this->placed = 0;
    }

    /**
     * The switch as this shell renders it.
     *
     * A shell refit does not recognise gets the component with nothing said
     * about it, which is the shape its own prop defaults to: a placement refit
     * cannot read is one it should not be dressing either.
     */
    private function tag(?string $container): string
    {
        $placement = $this->placements[$container] ?? null;

        if ($placement === null) {
            return sprintf('<x-%s />', $this->component);
        }

        [$variant, $classes] = $placement;

        return sprintf(
            '<x-%s variant="%s"%s />',
            $this->component,
            $variant,
            $classes === '' ? '' : sprintf(' class="%s"', $classes),
        );
    }

    /**
     * Which of the shells this offset is written inside, or null for neither.
     *
     * The nearest container that is still open, which is the one the markup at
     * this point belongs to. A library's own prefix is not spelled out — Flux
     * writes `<flux:sidebar>` and Sheaf `<x-ui.sidebar>`, and a third library
     * would write a third thing — so the name is matched after whatever prefix
     * the tag carries, and never as the first half of a longer one:
     * `<flux:sidebar.header>` is neither a sidebar nor a header.
     */
    private function container(string $source, int $offset): ?string
    {
        $before = substr($source, 0, $offset);
        $nearest = null;
        $at = -1;

        foreach (array_keys($this->placements) as $name) {
            $opens = $this->opens($before, $name);

            if ($opens !== null && $opens > $at && ! $this->closed($before, $name, $opens)) {
                $nearest = $name;
                $at = $opens;
            }
        }

        return $nearest;
    }

    /**
     * Where this container was last opened before the offset, if it was.
     */
    private function opens(string $before, string $name): ?int
    {
        $pattern = sprintf('/<[A-Za-z0-9_-]+[:.]%s(?![\w.-])/', preg_quote($name, '/'));

        if (preg_match_all($pattern, $before, $matches, PREG_OFFSET_CAPTURE) === 0) {
            return null;
        }

        /** @var array{string, int} $last */
        $last = end($matches[0]);

        return $last[1];
    }

    /**
     * Was it closed again before the offset?
     */
    private function closed(string $before, string $name, int $opens): bool
    {
        $pattern = sprintf('/<\/[A-Za-z0-9_-]+[:.]%s>/', preg_quote($name, '/'));

        return preg_match($pattern, substr($before, $opens)) === 1;
    }

    /**
     * The switch, on its own line above the tag at this offset.
     *
     * A tag sharing its line with something else gets the switch in front of it
     * instead, for the reason {@see BladeSweep::indent()} gives: re-indenting
     * around markup written mid-line would move markup that is not ours.
     */
    private function insert(string $source, int $offset, ?string $container): string
    {
        $tag = $this->tag($container);
        $indent = $this->indent($source, $offset);

        return $indent === ''
            ? substr_replace($source, $tag.' ', $offset, 0)
            : substr_replace($source, $tag."\n\n".$indent, $offset, 0);
    }
}
