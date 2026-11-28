<?php

declare(strict_types=1);

namespace Onelegstudios\Refit\Tasks;

use Onelegstudios\Refit\Contracts\Task;
use Onelegstudios\Refit\Layouts\LayoutChoice;
use Onelegstudios\Refit\Layouts\LayoutFamily;
use Onelegstudios\Refit\Plan\Actions\DeleteFile;
use Onelegstudios\Refit\Plan\Plan;
use Onelegstudios\Refit\Plan\Report;
use Onelegstudios\Refit\Plan\Stage;
use Onelegstudios\Refit\Project\Project;

/**
 * Drop the layouts the application does not render.
 *
 * The kit builds both of its shells the same way: `layouts/<family>.blade.php`
 * renders exactly one of the variants sitting in `layouts/<family>/`, and the
 * rest are dead weight from the first commit onwards.
 *
 * Which one survives is not asked here. The run has already asked it — the layout
 * question comes before the task list, and {@see LayoutChoice} is the answer — so
 * this reads {@see Project::renders()} and keeps whichever variant the run is
 * going to leave rendered. Pick a new shell and this task together and the
 * deletions follow the choice; pick the task alone and they follow the kit, which
 * is what it did before there was a question.
 *
 * Both families are one task because they are one decision. Every kit ships both,
 * so they are always offered together, and the evidence is the same in each case —
 * a layout naming the variant it renders. The plan still lists each deletion, so a
 * single answer hides nothing. Pass your own families to the constructor if your
 * views are laid out differently.
 */
final class KeepOneLayout implements Task
{
    /**
     * @param  list<string>  $families  each the delegating layout's filename and the folder of variants beside it
     */
    public function __construct(private readonly array $families = LayoutFamily::FAMILIES) {}

    public function key(): string
    {
        return 'single-layout';
    }

    public function group(): TaskGroup
    {
        return TaskGroup::Cleanup;
    }

    public function label(): string
    {
        return 'Delete the layouts the kit does not render';
    }

    public function hint(): string
    {
        return 'Keeps only the layout you chose in each family';
    }

    public function appliesTo(Project $project): bool
    {
        foreach (LayoutFamily::all($this->families) as $family) {
            if ($this->unused($project, $family) !== []) {
                return true;
            }
        }

        return false;
    }

    public function contribute(Plan $plan, Project $project, Report $report): void
    {
        foreach (LayoutFamily::all($this->families) as $family) {
            $keep = $project->renders($family->name);

            foreach ($this->unused($project, $family) as $name) {
                $plan->add(Stage::Move, new DeleteFile(
                    $family->variant($name),
                    sprintf('delete %s (keeping "%s")', $family->variant($name), $keep),
                ));
            }
        }
    }

    /**
     * The variants of a family nothing is going to render.
     *
     * @return list<string>
     */
    private function unused(Project $project, LayoutFamily $family): array
    {
        $keep = $project->renders($family->name);

        if ($keep === null) {
            return [];
        }

        return array_values(array_filter(
            $family->variants($project),
            static fn (string $name): bool => $name !== $keep,
        ));
    }
}
