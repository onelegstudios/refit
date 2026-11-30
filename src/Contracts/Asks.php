<?php

declare(strict_types=1);

namespace Onelegstudios\Refit\Contracts;

use Onelegstudios\Refit\Project\Project;
use Onelegstudios\Refit\Questions\Answers;
use Onelegstudios\Refit\Questions\Question;

/**
 * A task with follow-up questions of its own, implemented alongside {@see Task}.
 *
 * Questions are put only for the tasks the user picked, and only once the
 * library and the icon set are settled, so a question can be written against the
 * project the task is going to rewrite.
 *
 * @see /docs/custom-tasks#asking-a-follow-up-question
 */
interface Asks
{
    /**
     * The questions to put to the user before this task plans anything.
     *
     * Narrow them to the project in front of you, the way `appliesTo()` narrows
     * the task itself. A question left with a single option is not asked.
     *
     * @return list<Question>
     */
    public function questions(Project $project): array;

    /**
     * The task to plan with, now that its questions have answers. Returns a new
     * task rather than mutating this one, so the registered instance stays
     * answer-free.
     */
    public function answered(Answers $answers): Task;
}
