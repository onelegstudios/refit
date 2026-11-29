<?php

declare(strict_types=1);

namespace Onelegstudios\Refit\Tasks;

/**
 * What kind of decision a task is, which is also the order it is offered in.
 *
 * The groups answer the question the user is actually weighing — whether they
 * want files moved, new behaviour, the existing screens restyled, or things
 * deleted — and they read from the most invasive to the least, with the
 * deletions last. The backing value is the sort key, so the order lives in one
 * place; the gaps leave room for a group between two of these later.
 */
enum TaskGroup: int
{
    /** Moving, renaming and reshaping the view tree. */
    case Structure = 10;

    /** Behaviour the kit does not ship at all. */
    case Features = 20;

    /** Restyling or repositioning what is already there. */
    case Appearance = 30;

    /** Deleting what the project has stopped needing. */
    case Cleanup = 40;

    public function label(): string
    {
        return match ($this) {
            self::Structure => 'Structure',
            self::Features => 'Features',
            self::Appearance => 'Appearance',
            self::Cleanup => 'Cleanup',
        };
    }
}
