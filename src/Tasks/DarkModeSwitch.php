<?php

declare(strict_types=1);

namespace Onelegstudios\Refit\Tasks;

use Onelegstudios\Refit\Appearance\SwitchComponent;
use Onelegstudios\Refit\Appearance\SwitchControls;
use Onelegstudios\Refit\Appearance\SwitchVariant;
use Onelegstudios\Refit\Appearance\ThemeRuntime;
use Onelegstudios\Refit\Contracts\Asks;
use Onelegstudios\Refit\Contracts\Task;
use Onelegstudios\Refit\Icons\IconMap;
use Onelegstudios\Refit\Icons\IconStrategy;
use Onelegstudios\Refit\Libraries\Flux\OverrideGenerator;
use Onelegstudios\Refit\Libraries\Flux\Overrides;
use Onelegstudios\Refit\Libraries\SheafLibrary;
use Onelegstudios\Refit\Plan\Actions\DeleteFile;
use Onelegstudios\Refit\Plan\Actions\DropAppearanceRow;
use Onelegstudios\Refit\Plan\Actions\RemoveLinesContaining;
use Onelegstudios\Refit\Plan\Actions\RenameRouteReferences;
use Onelegstudios\Refit\Plan\Actions\RenderDarkModeSwitch;
use Onelegstudios\Refit\Plan\Actions\WriteFile;
use Onelegstudios\Refit\Plan\Plan;
use Onelegstudios\Refit\Plan\Report;
use Onelegstudios\Refit\Plan\Stage;
use Onelegstudios\Refit\Project\Project;
use Onelegstudios\Refit\Questions\Answers;
use Onelegstudios\Refit\Questions\Question;
use Symfony\Component\Finder\Finder;

/**
 * Install a dark mode switch, and put it in the shell.
 *
 * The kit gives light and dark a settings page and nowhere else. Flux's runtime
 * is loaded on every page, the theme is already stored per browser, and the only
 * way to change it is to open the user menu, go to Settings, and find the third
 * tab — three clicks away from the page you wanted to read differently. Every
 * application that takes dark mode seriously has the control in the chrome
 * instead, and this is that control: one anonymous Blade component, written into
 * the project, rendered above the user menu by {@see RenderDarkModeSwitch}.
 *
 * Nothing is asked. Every shape {@see SwitchVariant} knows goes into the
 * component, and which one a shell wears is a property of the shell rather than
 * a matter of taste: a sidebar has a column of width going spare, so it gets the
 * segmented control across it; a header has other people's icons in it already,
 * so it gets the cycling button, which is one icon wide and still reaches all
 * three appearances. {@see RenderDarkModeSwitch} is where that is written down.
 *
 * The rest of the shapes come along with them, because they are in the same
 * file: a second placement asks for one by name —
 * `<x-dark-mode-switch variant="toggle" />` — and changing a shell's mind
 * afterwards is a word in a layout rather than another run of a command whose
 * changes are one-way. {@see SwitchComponent} is what composes them.
 *
 * What the switch is *made* of is not asked, because the project has already
 * answered it: every shape is built out of the library's own components, so a
 * switch is `flux:switch` or `x-ui.switch`, a button is that library's button in
 * its quiet variant, and three segments are its segmented radio group — the same
 * component the kit's own appearance page is written in. The control picks up
 * the accent colour, the focus ring and the sizing the rest of the application
 * has, and restyling the library's button restyles this one too.
 * {@see SwitchControls} is where the two spellings are kept.
 *
 * What is left hand-written is the markup no library ships: the row a switch
 * sits in between its icons, and the spans that swap one icon for another. The
 * bindings are {@see ThemeRuntime}'s, because a switch is a boolean and an
 * appearance is three words, and neither library has a field behind this control
 * to model. {@see SwitchComponent} is what puts the two together.
 *
 * The icons are spelled in whichever set the run is heading for, and on a Lucide
 * run the task brings its own artwork for them — the same thing the settings
 * icons do, and for the same reason: nothing else in the run can know a name is
 * coming.
 *
 * Nothing is offered on a project heading for a library whose dark mode refit
 * cannot write, the way a corner no library can spell is not offered either. The
 * two it ships both qualify.
 */
final class DarkModeSwitch implements Asks, Task
{
    /**
     * The component this writes, as a bare name.
     *
     * Loose in `resources/views/components`, where an anonymous component goes.
     * "Group components into folders" moves it on into `layout/` beside the user
     * menu it sits with, if that task is picked too.
     */
    public const string COMPONENT = 'dark-mode-switch';

    /**
     * The component it is rendered above, as a bare name.
     */
    public const string ANCHOR = 'desktop-user-menu';

    /**
     * The route the kit's appearance settings page answers to, which is what
     * names it in the menu, in the routes and in anything else that links to it.
     */
    public const string ROUTE = 'appearance.edit';

    /**
     * What to do about that page, once the chrome has a switch of its own.
     */
    public const string KEEP = 'keep';

    public const string REMOVE = 'remove';

    /**
     * The route the kit's own tests are pointed at once the appearance page has
     * gone.
     *
     * They name the appearance page as an example rather than as a destination:
     * `EmailVerificationTest` asks what an unverified user gets when they open a
     * page behind the `verified` middleware, and the appearance page happens to
     * be one. The security page is another, written into the same middleware
     * group two lines further down every kit's `routes/settings.php` — so the
     * test keeps asking the question it was written to ask.
     */
    public const string INSTEAD = 'security.edit';

    /**
     * Where refit will repoint a `route()` call, and where it will not.
     *
     * A test naming a route is naming an example; application code naming one is
     * naming a destination, and a destination is a decision to leave to the
     * person who made it.
     *
     * @var list<string>
     */
    private const array REPOINTED = ['tests'];

    /** @var list<string> */
    private const array REPORTED = ['app'];

    public const string LIGHT = 'light';

    public const string DARK = 'dark';

    public const string SYSTEM = 'system';

    /**
     * The shape the component falls back to where nothing names one.
     *
     * The cycling button: one icon wide, so it fits wherever a placement of your
     * own is likely to be, and it still reaches all three appearances. It is
     * also what the header wears, so the component's default and the shape most
     * projects see are the same thing.
     */
    public const SwitchVariant DEFAULT = SwitchVariant::Cycle;

    /**
     * The icon each appearance wears, as Heroicons spells it.
     *
     * Heroicons because that is the set the kit speaks and the one every
     * translation in {@see IconMap} starts from. All three are names the kit's
     * own appearance page already writes, so a run that changes icon set is
     * already translating them — this table is what lets the switch be written
     * with the result rather than with the Flux spelling.
     *
     * All three are needed whichever shape was picked, because every shape is
     * written into the component and the two that reach `system` need something
     * to draw it with.
     *
     * @var array<string, string>
     */
    public const array ICONS = [
        self::LIGHT => 'sun',
        self::DARK => 'moon',
        self::SYSTEM => 'computer-desktop',
    ];

    /**
     * Where the component is written.
     */
    public const string WHERE = 'resources/views/components/'.self::COMPONENT.'.blade.php';

    /**
     * The import a class-component kit's route file carries for the page's
     * Livewire class, which has nothing left to name once the route has gone.
     */
    private const string IMPORT = 'Settings\\Appearance;';

    /**
     * @param  string  $anchor  the component the switch is rendered above
     * @param  string  $settings  what becomes of the appearance settings page — {@see KEEP} or {@see REMOVE}
     * @param  array<string, array{string, string}>  $placements  container => the shape it gets and the classes it wears
     * @param  OverrideGenerator  $generator  the Lucide artwork refit bundles, which is what a Flux project draws a Lucide icon from
     */
    public function __construct(
        private readonly string $anchor = self::ANCHOR,
        private readonly array $placements = RenderDarkModeSwitch::PLACEMENTS,
        private readonly OverrideGenerator $generator = new OverrideGenerator,
        private readonly string $settings = self::KEEP,
    ) {}

    public function key(): string
    {
        return 'dark-mode-switch';
    }

    public function group(): TaskGroup
    {
        return TaskGroup::Structure;
    }

    public function label(): string
    {
        return 'Add a dark mode switch to the shell';
    }

    public function hint(): string
    {
        return 'Installs a switch component and renders it above the user menu in both app shells';
    }

    public function appliesTo(Project $project): bool
    {
        if ($project->exists(self::WHERE) || ! $this->writable($project)) {
            return false;
        }

        $action = $this->action();

        foreach ($project->blades() as $path) {
            if ($action->anchors($project->get($path)) !== []) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<Question>
     */
    public function questions(Project $project): array
    {
        if (! $this->writable($project) || $this->page($project) === null) {
            // Nothing to ask about: a kit whose appearance page has already gone
            // is a kit with one control rather than two.
            return [];
        }

        return [new Question(
            key: 'settings',
            label: 'And the appearance page in the settings?',
            options: [
                self::KEEP => 'Keep it — the same choice in two places, which is where the kit leaves it',
                self::REMOVE => 'Remove it — the switch in the chrome becomes the only one',
            ],
            default: self::KEEP,
            hint: 'Removing it deletes the page, its route and its row in the settings menu.',
        )];
    }

    public function answered(Answers $answers): Task
    {
        return new self($this->anchor, $this->placements, $this->generator, $answers->get('settings'));
    }

    public function contribute(Plan $plan, Project $project, Report $report): void
    {
        $runtime = ThemeRuntime::for($project->target);
        $icons = $this->icons($project);

        // Neither branch is reachable through a prompt: the task is not offered
        // where it cannot be written. This is --answers, which resolves a task by
        // key without asking whether it applies, or a run driving the task by
        // hand. Worth a line rather than a silent no-op.
        if ($runtime === null) {
            $report->warn(sprintf(
                'Left the dark mode switch out — refit does not know how %s holds the appearance.',
                $project->target?->label() ?? 'this library',
            ));

            return;
        }

        if ($icons === []) {
            $report->warn(
                'Left the dark mode switch out — the icon set this run is heading for cannot spell '
                .'all three appearances, and a switch is icons and nothing else.',
            );

            return;
        }

        $this->bundleArtwork($plan, $project, $icons);

        $plan->add(Stage::Write, new WriteFile(
            self::WHERE,
            (new SwitchComponent(self::DEFAULT, $runtime, $this->controls($project), $icons))->render(),
            sprintf('write  %s (every shape, %s by default)', self::WHERE, self::DEFAULT->shape()),
        ));

        // In the reconcile stage, because the shell is not settled before it: a
        // target may have rewritten the chrome from its own stubs, and refit's
        // own layout tasks may have deleted or flattened half the family.
        $plan->add(Stage::Reconcile, $this->action());

        if ($this->settings === self::REMOVE) {
            $this->removePage($plan, $project, $report);
        }

        $report->note(sprintf(
            'The dark mode switch is in the chrome: %s. Every other shape is in the component as well — '
            .'<x-%s variant="toggle" /> renders a switch wherever you want one. %s',
            $this->shapes(),
            self::COMPONENT,
            $this->settings === self::REMOVE
                ? 'The settings no longer offer the choice; this is the only control now.'
                : 'The appearance settings page keeps its own control.',
        ));
    }

    /**
     * Take the appearance page out of the settings, now that the chrome has the
     * same control in it.
     *
     * Three things name the page and all three have to go together, because two
     * of them fail loudly without the third: `route('appearance.edit')` throws
     * once the route is gone, and the route points at a view that is no longer
     * there. The page and its class are deleted, the lines that route to it come
     * out of wherever they were written, and {@see DropAppearanceRow} takes the
     * row out of the settings menu in the reconcile pass — after the other tasks
     * have finished moving that menu around.
     *
     * Anything else that names the route is reported rather than rewritten. In a
     * stock kit that is one line in `EmailVerificationTest`, which uses the
     * appearance page as a page behind the `verified` middleware; another
     * verified route is all it wants, and choosing which is not refit's call.
     */
    private function removePage(Plan $plan, Project $project, Report $report): void
    {
        $page = $this->page($project);

        if ($page === null) {
            // Only reachable through --answers, since the question is not put to
            // a project with no appearance page to remove.
            $report->warn('Left the settings alone — refit found no appearance page in them.');

            return;
        }

        $plan->add(Stage::Move, new DeleteFile($page, sprintf('delete %s (the appearance settings page)', $page)));

        foreach ($this->livewireClass($project) as $class) {
            $plan->add(Stage::Move, new DeleteFile($class, sprintf('delete %s (its Livewire component)', $class)));
        }

        foreach ($this->routeFiles($project) as $file) {
            $plan->add(Stage::Write, new RemoveLinesContaining(
                $file,
                self::ROUTE,
                sprintf('edit   %s — drop the route the appearance page answered to', $file),
            ));

            if (str_contains($project->get($file), self::IMPORT)) {
                $plan->add(Stage::Write, new RemoveLinesContaining(
                    $file,
                    self::IMPORT,
                    sprintf('edit   %s — drop the import that route needed', $file),
                ));
            }
        }

        $plan->add(Stage::Reconcile, new DropAppearanceRow(self::ROUTE));

        $this->repoint($plan, $project, $report);
    }

    /**
     * Deal with the PHP that still names the route the page answered to.
     *
     * `route()` on a name Laravel cannot find throws, so this is not tidying:
     * every one of these is a page that stops rendering or a test that stops
     * passing. The kit's own are in its tests, naming the appearance page as an
     * example of a page behind the `verified` middleware, and those are
     * rewritten to {@see INSTEAD} — the same example, still behind the same
     * middleware.
     *
     * Everything else is named in the report instead. Application code pointing
     * at the appearance page is pointing somewhere on purpose, and where it
     * should point now is not refit's call.
     */
    private function repoint(Plan $plan, Project $project, Report $report): void
    {
        $tests = $this->naming($project, self::REPOINTED);

        if ($tests !== [] && $this->routed($project, self::INSTEAD)) {
            $plan->add(Stage::Write, new RenameRouteReferences(self::ROUTE, self::INSTEAD, self::REPOINTED));

            $report->note(sprintf(
                'Pointed %s at route("%s") — the appearance page was standing in for a page behind the '
                .'`verified` middleware, and the security page is another one.',
                implode(', ', $tests),
                self::INSTEAD,
            ));

            $tests = [];
        }

        $left = [...$tests, ...$this->naming($project, self::REPORTED)];

        if ($left !== []) {
            $report->warn(sprintf(
                'Removed the appearance settings page, and %s still names route("%s"): point %s at '
                .'another route, or it will throw where the page used to be.',
                implode(', ', $left),
                self::ROUTE,
                count($left) === 1 ? 'it' : 'them',
            ));
        }
    }

    /**
     * Does this project still route to the name a rewrite would point at?
     */
    private function routed(Project $project, string $route): bool
    {
        foreach ((array) glob($project->path('routes').'/*.php') as $file) {
            if (str_contains($project->get('routes/'.basename((string) $file)), $route)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The appearance page's view, wherever this kit keeps its Livewire views.
     *
     * Read off the tree rather than built from a path, because the two kinds of
     * kit disagree about both the folder and the filename: a single-file
     * component is `pages/settings/⚡appearance.blade.php`, prefix and all, and a
     * class component's view is `livewire/settings/appearance.blade.php`.
     */
    private function page(Project $project): ?string
    {
        foreach ($project->blades() as $path) {
            if (preg_match('#/settings/[^/]*appearance\.blade\.php$#', $path) === 1) {
                return $path;
            }
        }

        return null;
    }

    /**
     * Its Livewire class, on the kit that keeps one.
     *
     * @return list<string>
     */
    private function livewireClass(Project $project): array
    {
        return array_values(array_filter(
            $project->livewireClasses(),
            static fn (string $path): bool => str_ends_with($path, '/Settings/Appearance.php'),
        ));
    }

    /**
     * The route files that name it.
     *
     * @return list<string>
     */
    private function routeFiles(Project $project): array
    {
        $files = [];

        foreach ((array) glob($project->path('routes').'/*.php') as $file) {
            $path = 'routes/'.basename((string) $file);

            if (str_contains($project->get($path), self::ROUTE)) {
                $files[] = $path;
            }
        }

        return $files;
    }

    /**
     * The PHP under these directories that names the route.
     *
     * The views are the sweep's and the routes are the plan's; this is the rest
     * of the project — in a stock kit, one test.
     *
     * @param  list<string>  $directories
     * @return list<string>
     */
    private function naming(Project $project, array $directories): array
    {
        $directories = array_values(array_filter(
            $directories,
            static fn (string $directory): bool => is_dir($project->path($directory)),
        ));

        if ($directories === []) {
            return [];
        }

        $found = [];

        foreach (Finder::create()->files()->in(array_map($project->path(...), $directories))->name('*.php')->contains(self::ROUTE) as $file) {
            $path = str_replace($project->path().DIRECTORY_SEPARATOR, '', $file->getPathname());

            if (! in_array($path, $this->livewireClass($project), true)) {
                $found[] = str_replace(DIRECTORY_SEPARATOR, '/', $path);
            }
        }

        sort($found);

        return $found;
    }

    private function action(): RenderDarkModeSwitch
    {
        return new RenderDarkModeSwitch(self::COMPONENT, $this->anchor, $this->placements);
    }

    /**
     * What each shell is getting, for the line the run report writes.
     */
    private function shapes(): string
    {
        $said = [];

        foreach ($this->placements as $container => [$variant]) {
            $shape = SwitchVariant::tryFrom($variant);

            $said[] = sprintf('%s in the %s', $shape?->shape() ?? $variant, $container);
        }

        return implode(', ', $said);
    }

    /**
     * Can a switch be written for this project at all?
     *
     * Two things have to be true, and neither is about the shape: refit has to
     * know where the library keeps the appearance, and the icon set the run is
     * heading for has to be able to spell all three of them. A switch is icons
     * and nothing else, so one that cannot draw an appearance is not a switch.
     */
    private function writable(Project $project): bool
    {
        return ThemeRuntime::for($project->target) !== null && $this->icons($project) !== [];
    }

    /**
     * The components the switch is built out of, as the library this project is
     * ending on ships them.
     *
     * Flux when nothing has been chosen yet, because Flux is what the kit ships.
     */
    private function controls(Project $project): SwitchControls
    {
        return SwitchControls::for(
            $project->target?->vocabulary(),
            $project->targets(SheafLibrary::KEY),
        );
    }

    /**
     * The icons the switch wears on this run, in the set the run is heading for.
     *
     * All three, whichever shape was chosen, because every shape is written into
     * the component. All or nothing with it: a set refit cannot spell every
     * appearance in gets none of them, rather than a component with one icon
     * missing from the middle of a shape.
     *
     * No strategy means nobody has asked the icon question yet — a test, or a
     * task driven by hand. The kit ships Heroicons, so Heroicons is the honest
     * assumption, the same way Flux is for the library.
     *
     * @return array<string, string>
     */
    private function icons(Project $project): array
    {
        $named = [];

        foreach (self::ICONS as $mode => $heroicon) {
            $name = match ($project->icons ?? IconStrategy::Keep) {
                IconStrategy::Keep, IconStrategy::Heroicons => $heroicon,
                IconStrategy::Lucide => $this->lucide($heroicon),
                IconStrategy::Phosphor => $this->phosphor($heroicon),
            };

            if ($name === null) {
                return [];
            }

            $named[$mode] = $name;
        }

        return $named;
    }

    /**
     * The Lucide name, where refit bundles something to draw it with.
     *
     * The artwork is asked about here rather than when it is written, for the
     * reason {@see OpenLayoutsToGuests} gives: a name with no drawing behind it
     * is not a name this task can offer, because Flux would fall back to its own
     * Heroicons and put one icon from the set the project is leaving in the
     * middle of the new one.
     */
    private function lucide(string $heroicon): ?string
    {
        $lucide = IconMap::toLucide($heroicon);

        return $lucide !== null && $this->generator->has($lucide) ? $lucide : null;
    }

    /**
     * The Phosphor name, carrying the mark Sheaf's icon component reads a set
     * that is not its default by — the same prefix the Phosphor sweep puts on
     * every other name in the tree.
     */
    private function phosphor(string $heroicon): ?string
    {
        $phosphor = IconMap::toPhosphor($heroicon);

        return $phosphor === null ? null : SheafLibrary::PHOSPHOR_PREFIX.$phosphor;
    }

    /**
     * Bring the artwork for the icons this switch draws itself with.
     *
     * Flux draws Lucide through override files, and the icon pass generates one
     * for every Lucide name the project already uses. All three of these are
     * names the kit's appearance page writes, so in a stock kit the pass is
     * already bringing them — which is exactly why the plan is asked first: the
     * same file planned twice is a preview line promising work nobody needs. What
     * this covers is the kit that has had its appearance page taken out, where
     * refit is the only thing naming them.
     *
     * Nothing to do on any other run. Heroicons needs no file at all — both
     * libraries resolve a bare name out of the set themselves — and Phosphor
     * arrives as a Composer package with Sheaf.
     *
     * @param  array<string, string>  $icons
     */
    private function bundleArtwork(Plan $plan, Project $project, array $icons): void
    {
        if (($project->icons ?? IconStrategy::Keep) !== IconStrategy::Lucide) {
            return;
        }

        foreach ($icons as $mode => $name) {
            $path = Overrides::icon($name);

            if ($plan->writes($path)) {
                continue;
            }

            $plan->add(Stage::Write, new WriteFile(
                $path,
                $this->generator->render($name),
                sprintf('write  %s (Lucide "%s", for the dark mode switch\'s %s)', $path, $name, $mode),
            ));
        }
    }
}
