<?php

declare(strict_types=1);

namespace Onelegstudios\Refit\Plan\Actions;

use Onelegstudios\Refit\Blade\Edits;
use Onelegstudios\Refit\Blade\Tag;
use Onelegstudios\Refit\Blade\TagParser;
use Onelegstudios\Refit\Plan\Report;
use Onelegstudios\Refit\Project\Project;
use Onelegstudios\Refit\Tasks\ProfileImage;

/**
 * Show the uploaded image where the chrome was showing initials.
 *
 * The kit draws the signed-in user four or five times over: the sidebar's
 * footer, the row inside the menu that opens from it, the mobile header's
 * trigger and the row inside that menu. Every one of them is initials on a
 * tinted square, and every one of them is the same person — so once there is an
 * image, every one of them is where it belongs.
 *
 * What identifies them is not a path and not a tag. It is the one attribute they
 * all carry:
 *
 *     :initials="auth()->user()->initials()"
 *
 * "Draw the signed-in user" is exactly what that says, and nothing else in the
 * kit says it — a team switcher names a team, and the teams page's member list
 * names `$member['initials']`, so neither is touched. Reading the attribute
 * rather than the file is also what survives everything that moves this markup:
 * `install:features` deletes one of the two shells, refit's own layout tasks
 * flatten and delete them, and a Sheaf run rewrites both from stubs.
 *
 * The image is added beside the initials rather than in place of them, because
 * both libraries' avatars fall back to the initials when the source is null —
 * which is every user who has not uploaded one, and every user on the day the
 * column is added. One attribute covers both states, so there is no condition to
 * write and nothing to get wrong on a half-filled users table.
 *
 * Which attribute depends on the component, and {@see IMAGE} is that table. An
 * avatar takes the image as `src`. Flux's profile components take it as `avatar`
 * and hand it to the avatar they render inside themselves as `src`, which is why
 * the table is keyed by tag rather than being one attribute name.
 *
 * Both libraries' spellings are in it, because this runs after the migration
 * that renames Flux's tags — the task order puts a task's actions behind the
 * library's in the same stage — so on a Sheaf run these tags are already Sheaf's
 * by the time this reads them.
 *
 * A tag that already names its image attribute is left alone: the value sitting
 * there is a decision the application has already made.
 *
 * @see ProfileImage
 */
final class ShowAvatarInChrome extends BladeSweep
{
    /**
     * What each component calls the image, in both libraries' spellings.
     *
     * @var array<string, string>
     */
    public const array IMAGE = [
        'flux:avatar' => 'src',
        'x-ui.avatar' => 'src',
        'flux:profile' => 'avatar',
        'flux:sidebar.profile' => 'avatar',
    ];

    /**
     * The attribute that marks a component as drawing the signed-in user.
     */
    private const string MARKER = ':initials';

    /**
     * What it has to be bound to, with the whitespace taken out so a value
     * written across two lines still reads as the same expression.
     */
    private const string USER = 'auth()->user()->initials()';

    private int $shown = 0;

    /**
     * @param  string  $expression  what the image attribute is bound to
     */
    public function __construct(
        private readonly string $expression = 'auth()->user()->avatarUrl()',
        private readonly TagParser $parser = new TagParser,
    ) {}

    public function describe(): string
    {
        return 'rewrite the user menu — the uploaded image where the initials were';
    }

    /**
     * Does this source draw the signed-in user anywhere?
     *
     * Public so the task can ask before it offers the question at all: a kit
     * whose chrome names no initials has nothing for this to swap.
     */
    public function draws(string $source): bool
    {
        return $this->targets($source) !== [];
    }

    protected function transform(string $source, string $path, Project $project, Report $report): string
    {
        $edits = new Edits;

        foreach ($this->targets($source) as $tag) {
            [$offset, $text] = $this->insertion($source, $tag);

            $edits->replace($offset, 0, $text);

            $this->shown++;
        }

        return $edits->isEmpty() ? $source : $edits->apply($source);
    }

    /**
     * Where the attribute goes, and what it looks like there.
     *
     * The kit writes these tags both ways — a short one on a single line, a long
     * one an attribute per line — and an attribute appended after the tag name
     * would leave the second kind with one attribute up beside the name and the
     * rest below it. So a tag already written across lines gets another line, at
     * the indent its own attributes stand at, and everything else gets the
     * attribute straight after the name.
     *
     * @return array{int, string}
     */
    private function insertion(string $source, Tag $tag): array
    {
        $attribute = sprintf(':%s="%s"', self::IMAGE[$tag->name], $this->expression);
        $last = null;

        foreach ($tag->attributes as $candidate) {
            if ($last === null || $candidate->offset > $last->offset) {
                $last = $candidate;
            }
        }

        $indent = $last === null ? '' : $this->indent($source, $last->offset);

        return $last !== null && $indent !== ''
            ? [$last->offset + $last->length, "\n".$indent.$attribute]
            : [$tag->nameOffset() + strlen($tag->name), ' '.$attribute];
    }

    /**
     * Every tag in this source that draws the signed-in user's initials and has
     * no image to draw instead.
     *
     * @return list<Tag>
     */
    private function targets(string $source): array
    {
        $targets = [];

        foreach (['flux:', 'x-ui.'] as $prefix) {
            foreach ($this->parser->parse($source, $prefix) as $tag) {
                $image = self::IMAGE[$tag->name] ?? null;

                if ($image === null || $tag->has($image) || $tag->has(':'.$image)) {
                    continue;
                }

                $initials = $tag->attribute(self::MARKER);

                if ($initials === null
                    || preg_replace('/\s+/', '', (string) $initials->value) !== self::USER) {
                    continue;
                }

                $targets[] = $tag;
            }
        }

        return $targets;
    }

    protected function finish(Report $report): void
    {
        if ($this->shown === 0) {
            $report->warn(
                'The chrome still shows initials — refit found nothing in it drawing '
                .'auth()->user()->initials(). The uploader works either way; add '
                .':src="auth()->user()->avatarUrl()" to the avatar in your user menu yourself.',
            );

            return;
        }

        $report->note(sprintf(
            'The user menu shows the uploaded image in %d place(s), and the initials wherever there is no image yet.',
            $this->shown,
        ));
    }
}
