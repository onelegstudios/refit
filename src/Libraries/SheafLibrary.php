<?php

declare(strict_types=1);

namespace Onelegstudios\Refit\Libraries;

use Onelegstudios\Refit\Contracts\Library;
use Onelegstudios\Refit\Icons\IconMap;
use Onelegstudios\Refit\Icons\IconStrategy;
use Onelegstudios\Refit\Libraries\Sheaf\ComponentMap;
use Onelegstudios\Refit\Libraries\Sheaf\Components;
use Onelegstudios\Refit\Libraries\Sheaf\LayoutStubs;
use Onelegstudios\Refit\Plan\Actions\AddAttribute;
use Onelegstudios\Refit\Plan\Actions\AddressModalDispatches;
use Onelegstudios\Refit\Plan\Actions\ApplyThemeBeforePaint;
use Onelegstudios\Refit\Plan\Actions\BindModalState;
use Onelegstudios\Refit\Plan\Actions\CarryOtpValue;
use Onelegstudios\Refit\Plan\Actions\FollowSidebarCollapse;
use Onelegstudios\Refit\Plan\Actions\JoinDropdownPlacement;
use Onelegstudios\Refit\Plan\Actions\MapComponentTags;
use Onelegstudios\Refit\Plan\Actions\MergeBrandVariants;
use Onelegstudios\Refit\Plan\Actions\MuteSecondaryText;
use Onelegstudios\Refit\Plan\Actions\OrderThemeImport;
use Onelegstudios\Refit\Plan\Actions\PlaceDropdownChildren;
use Onelegstudios\Refit\Plan\Actions\PreserveTextAlignment;
use Onelegstudios\Refit\Plan\Actions\PromoteContentsToLabel;
use Onelegstudios\Refit\Plan\Actions\RaiseSidebarDropdowns;
use Onelegstudios\Refit\Plan\Actions\RebindAppearanceToTheme;
use Onelegstudios\Refit\Plan\Actions\RestoreButtonRow;
use Onelegstudios\Refit\Plan\Actions\RestructureBrandLogo;
use Onelegstudios\Refit\Plan\Actions\RestructureCallouts;
use Onelegstudios\Refit\Plan\Actions\RestructureOverlays;
use Onelegstudios\Refit\Plan\Actions\RewriteIconNames;
use Onelegstudios\Refit\Plan\Actions\RewriteToastCalls;
use Onelegstudios\Refit\Plan\Actions\RunProcess;
use Onelegstudios\Refit\Plan\Actions\ScopeCollapseToSidebar;
use Onelegstudios\Refit\Plan\Actions\ShadeSubtleSeparators;
use Onelegstudios\Refit\Plan\Actions\ShapeBadgePills;
use Onelegstudios\Refit\Plan\Actions\ShapeSegmentedGroups;
use Onelegstudios\Refit\Plan\Actions\SizeModalPanels;
use Onelegstudios\Refit\Plan\Actions\SizeNavItemIcons;
use Onelegstudios\Refit\Plan\Actions\SizeOutlineButtonIcons;
use Onelegstudios\Refit\Plan\Actions\SwitchIconSet;
use Onelegstudios\Refit\Plan\Actions\WireSheafRuntimes;
use Onelegstudios\Refit\Plan\Actions\WrapControlsInFields;
use Onelegstudios\Refit\Plan\Actions\YieldIconColour;
use Onelegstudios\Refit\Plan\Plan;
use Onelegstudios\Refit\Plan\Report;
use Onelegstudios\Refit\Plan\Stage;
use Onelegstudios\Refit\Project\LibraryInstall;
use Onelegstudios\Refit\Project\Project;
use Onelegstudios\Refit\Support\Composer;

/**
 * Sheaf UI — the first alternative target.
 *
 * Sheaf is distributed the way shadcn/ui is: a CLI copies component source into
 * `resources/views/components/ui/`, and the code is then the user's. That is the
 * opposite of Flux, and it decides most of what this class does differently:
 *
 * - components are installed by running Sheaf's own CLI, so nothing here authors
 *   a substitute for something Sheaf ships;
 * - there is no override directory and no internal-icon manifest, Sheaf's
 *   components being ordinary application Blade the icon scanner already reads;
 * - the chrome is a genuine rewrite rather than a rename.
 *
 * @see /docs/libraries#sheaf-ui
 */
final class SheafLibrary implements Library
{
    public const string KEY = 'sheaf';

    public const string PACKAGE = 'sheaf/cli';

    /** Where the CLI installs components, relative to the project root. */
    public const string COMPONENT_DIRECTORY = 'resources/views/components/ui';

    /** Written by `sheaf:init`, and the honest signal that it has been run. */
    public const string THEME_STYLESHEET = 'resources/css/theme.css';

    /** The component whose runtime is built on an npm primitive Sheaf never installs. */
    private const string PRIMITIVE_COMPONENT = 'select';

    /** The tag whose unwritten size the migration writes out. Flux's name, since it runs before the rename. */
    private const string HEADING_TAG = 'flux:heading';

    private const string HEADING_SIZE = 'size';

    /** Flux's own prop default, which `ComponentMap::VALUES` then translates to Sheaf's `xs`. */
    private const string HEADING_DEFAULT = 'base';

    /** The tag whose unwritten variant the migration writes out. Sheaf's name, since it runs after the rename. */
    private const string BADGE_TAG = 'x-ui.badge';

    private const string BADGE_VARIANT = 'variant';

    /** Sheaf's word for the tinted chip Flux draws when no variant is named at all. */
    private const string BADGE_TINT = 'outline';

    /**
     * What Sheaf's icon component reads a set that is not its default by: a bare
     * name is a Heroicon, `ps:` is Phosphor, `bk:` is Blade Icons. Public
     * because a task writing an icon of its own has to mark it the same way.
     */
    public const string PHOSPHOR_PREFIX = 'ps:';

    public function key(): string
    {
        return self::KEY;
    }

    public function label(): string
    {
        return 'Sheaf UI — replace Flux entirely';
    }

    public function hint(): string
    {
        return 'Installs Sheaf and rewrites every view onto it';
    }

    public function vocabulary(): Vocabulary
    {
        return new Vocabulary(
            prefix: 'x-ui.',
            iconTag: 'x-ui.icon',
            iconTagAttribute: 'name',
            // Sheaf takes a trailing icon through `iconAfter` and the leading
            // one through `icon`; the migration produces both.
            nameAttributes: ['icon', 'iconAfter'],
            // What the migration renames Flux's `subtle` to.
            // {@see ComponentMap::VALUES}
            quietVariant: 'ghost',
            // Sheaf has no `<x-ui.icon.home />` form, which is why the
            // migration collapses Flux's dotted tags rather than renaming them.
            dottedIconTag: null,
            // Sheaf's icon supports Heroicons' solid, mini and micro weights
            // natively, so nothing drops `variant="solid"` the way the Lucide
            // path does. Deliberately absent, not overlooked.
            variantAttribute: null,
            iconVariantAttribute: null,
        );
    }

    public function detect(string $root): ?LibraryInstall
    {
        $composer = new Composer($root);
        $installed = is_dir($root.'/'.self::COMPONENT_DIRECTORY);

        if (! $composer->has(self::PACKAGE) && ! $installed) {
            return null;
        }

        return new LibraryInstall(key: self::KEY);
    }

    /**
     * Nothing to refuse over. Sheaf not being installed is the first thing the
     * plan does about it, in `Stage::Dependencies`, where the user sees the
     * commands in the preview and agrees to them with everything else.
     */
    public function preflight(Project $project): array
    {
        return [];
    }

    /**
     * Sheaf's icon component reads Heroicons out of the box and can add Phosphor
     * at init time. Lucide would need a third artwork mechanism, so it is not
     * offered here.
     */
    public function iconStrategies(): array
    {
        return [IconStrategy::Heroicons, IconStrategy::Phosphor];
    }

    public function planIcons(Plan $plan, Project $project, IconStrategy $strategy, Report $report): void
    {
        // The kit's vendored Lucide overrides go with Flux, so their usages
        // have to name something the icon set actually has.
        $renames = [];

        foreach (array_keys(IconMap::LUCIDE_TO_HEROICONS) as $lucide) {
            $heroicon = IconMap::toHeroicons($lucide);

            if ($heroicon !== null) {
                $renames[$lucide] = $heroicon;
            }
        }

        if ($renames !== []) {
            $plan->add(Stage::Reconcile, new RewriteIconNames(
                $renames,
                'the kit\'s vendored Lucide names to Heroicons',
                $this->vocabulary(),
            ));
        }

        if ($strategy !== IconStrategy::Phosphor) {
            $report->note('Icons stay on Heroicons, which is what Sheaf\'s icon component reads by default.');

            return;
        }

        // Refit passes --with-phosphor when it runs `sheaf:init` itself. This
        // note is for a project that was initialised before refit saw it.
        if ($project->exists(self::THEME_STYLESHEET)) {
            $report->note(
                'Sheaf was already initialised, so refit could not pass --with-phosphor to `sheaf:init`. '
                .'Install the Phosphor icons yourself with `composer require wireui/phosphoricons`, '
                .'or the ps: names will not resolve.',
            );
        }

        // After the Lucide reconcile above, so its four names are Heroicons by
        // the time the table is asked about them.
        $plan->add(Stage::Reconcile, new SwitchIconSet(
            self::PHOSPHOR_PREFIX,
            IconMap::HEROICONS_TO_PHOSPHOR,
            'Phosphor',
            $this->vocabulary(),
        ));
    }

    public function planMigration(Plan $plan, Project $project, IconStrategy $strategy, Report $report): void
    {
        $this->planInstall($plan, $project, $strategy);

        $stubs = new LayoutStubs;

        $stubs->contribute($plan, $project, $report);

        // Ahead of the rename, because these read Flux's own arrangement and
        // end by putting Flux's longhand in the file for the rename to read.
        $plan->add(Stage::Reconcile, new RestructureOverlays);
        $plan->add(Stage::Reconcile, new RestructureCallouts);

        // And a placement Flux writes as two attributes, which have to become
        // the one value Sheaf reads before the rename sees them.
        $plan->add(Stage::Reconcile, new JoinDropdownPlacement);

        // The same move for a value never written down. The kit leaves `size`
        // off 56 of its headings and the two defaults disagree, so writing
        // Flux's own out makes the silent case a written one.
        $plan->add(Stage::Reconcile, new AddAttribute(
            self::HEADING_TAG,
            self::HEADING_SIZE,
            self::HEADING_DEFAULT,
        ));

        // And Flux's `variant="pill"`, split into the one word Flux still
        // spells the shape with, so the rename takes the shape and the variant
        // AddAttribute below supplies the tint.
        $plan->add(Stage::Reconcile, new ShapeBadgePills);

        $plan->add(Stage::Reconcile, new MapComponentTags);

        // The heading move again, for a default that runs the other way. Flux's
        // badge draws a tinted chip with no variant; Sheaf's defaults to `solid`
        // and paints white on near-black, and `outline` is its nearest tint.
        //
        // Keyed off the Sheaf tag rather than the Flux one, because Flux has no
        // word at all for the variant it defaults to — so the value is Sheaf's,
        // written onto a tag that already says `x-ui.`. A badge that named its
        // own variant keeps it.
        $plan->add(Stage::Reconcile, new AddAttribute(
            self::BADGE_TAG,
            self::BADGE_VARIANT,
            self::BADGE_TINT,
        ));

        // All of these read the tags the rename produced, so all of them come
        // after it. Each is a place where Sheaf's component renders what Flux's
        // rendered, differently enough that a rename alone leaves the view
        // looking broken.
        $plan->add(Stage::Reconcile, new MergeBrandVariants);
        $plan->add(Stage::Reconcile, new RestructureBrandLogo);
        $plan->add(Stage::Reconcile, new RestoreButtonRow);
        $plan->add(Stage::Reconcile, new PlaceDropdownChildren);
        $plan->add(Stage::Reconcile, new PreserveTextAlignment);
        $plan->add(Stage::Reconcile, new MuteSecondaryText);
        $plan->add(Stage::Reconcile, new ShadeSubtleSeparators);
        $plan->add(Stage::Reconcile, new PromoteContentsToLabel);
        $plan->add(Stage::Reconcile, new WrapControlsInFields);
        $plan->add(Stage::Reconcile, new ShapeSegmentedGroups);

        // The kit styles its collapsed sidebar rows against an attribute Flux
        // stamps and Sheaf does not, in class names rather than in tags — so the
        // rules survive the rename intact and inert.
        $plan->add(Stage::Reconcile, new FollowSidebarCollapse);

        // The same question from the other side: Sheaf's own components spell
        // the collapse as a `:has()` the whole document answers.
        $plan->add(Stage::Reconcile, new ScopeCollapseToSidebar);

        // A third read of Sheaf's own source, for a size escaped away: the nav
        // items hand their icon a class through a bag escaped twice. Phosphor's
        // artwork carries no dimensions, so the glyphs lay out at zero.
        $plan->add(Stage::Reconcile, new SizeNavItemIcons);

        // A fourth, in the component that one hands the class to. Sheaf's icon
        // colours itself at a specificity the caller cannot beat.
        $plan->add(Stage::Reconcile, new YieldIconColour);

        // The same kind of size on a button: Sheaf draws an outline icon a step
        // larger than Flux did.
        $plan->add(Stage::Reconcile, new SizeOutlineButtonIcons);

        // After the field wrapping, which reads the OTP's `name` to key its
        // error, because this takes the same attribute off.
        $plan->add(Stage::Reconcile, new CarryOtpValue);

        // One step further along: this reads the `name` -> `id` pairing the
        // rename performed, an unpaired modal having no open state to bind.
        $plan->add(Stage::Reconcile, new BindModalState);

        // And the size the kit gave every modal, which Sheaf puts on a wrapper
        // the dialog is teleported out of.
        $plan->add(Stage::Reconcile, new SizeModalPanels);

        // And the modals the kit closes from PHP. The event name is already
        // Sheaf's; the argument naming which modal it means is not.
        $plan->add(Stage::Reconcile, new AddressModalDispatches);

        // Also after the rename, reading `x-ui.dropdown`. The chrome refit
        // writes lands already lifted; kit components it merely puts in the
        // sidebar have to be lifted where they live.
        if (($sidebar = $stubs->sidebarComponents($project)) !== []) {
            $plan->add(Stage::Reconcile, new RaiseSidebarDropdowns($sidebar));
        }

        // The other half of a toast: the rename gets the container right and
        // leaves every call that fills it raising an event nothing answers.
        if (RewriteToastCalls::used($project)) {
            $plan->add(Stage::Reconcile, new RewriteToastCalls);
        }

        // Light and dark is the one part of the kit that lives in JavaScript,
        // so it survives the rename pointed at a magic about to stop existing.
        $plan->add(Stage::Reconcile, new RebindAppearanceToTheme);

        // And the other half of it. Sheaf's runtime registers itself on
        // `alpine:init`, a frame after the first paint, so without this the
        // hardcoded `dark` class is what the reader sees first.
        $plan->add(Stage::Reconcile, new ApplyThemeBeforePaint);
    }

    /**
     * Nothing to take out. Sheaf's components are copied into the application and
     * are the user's own files from that moment on, so there is no override
     * directory to unwind and no Blade directive to strip.
     *
     * Empty because there is nothing to do, not because it is waiting to be
     * filled in.
     */
    public function planTeardown(Plan $plan, Project $project, Report $report): void
    {
        //
    }

    /**
     * Put Sheaf in the project, to whatever extent it is not there already.
     *
     * Three steps, in the only order they work in, each skipped when it has
     * already been done. All three are `required`, because everything after them
     * rewrites views onto what they install.
     */
    private function planInstall(Plan $plan, Project $project, IconStrategy $strategy): void
    {
        if (! (new Composer($project->root))->has(self::PACKAGE)) {
            $plan->add(Stage::Dependencies, new RunProcess(
                ['composer', 'require', self::PACKAGE, '--no-interaction'],
                'Installing Sheaf\'s CLI',
                required: true,
            ));
        }

        if (! $project->exists(self::THEME_STYLESHEET)) {
            $plan->add(Stage::Dependencies, new RunProcess(
                $this->initCommand($strategy),
                'Initialising Sheaf',
                required: true,
            ));
        }

        // `sheaf:init` writes its import above Tailwind's, which pushes the
        // theme variables out of `@layer theme`. Planned blind when refit runs
        // the init itself, the line it moves not existing yet.
        $ordered = $project->exists(OrderThemeImport::STYLESHEET)
            && ! OrderThemeImport::misordered($project->get(OrderThemeImport::STYLESHEET));

        if (! $project->exists(self::THEME_STYLESHEET) || ! $ordered) {
            $plan->add(Stage::Write, new OrderThemeImport);
        }

        foreach ($this->missingComponents($project) as $component) {
            $command = ['php', 'artisan', 'sheaf:install', $component, '--no-interaction'];

            // A folder with parts missing. Sheaf asks what to do about a
            // component that already exists, and without a terminal the install
            // dies on it. `--force` is the only flag that skips the question.
            if ($project->exists(self::COMPONENT_DIRECTORY.'/'.$component)) {
                $command[] = '--force';
            }

            $plan->add(Stage::Dependencies, new RunProcess(
                $command,
                sprintf('Installing Sheaf\'s "%s"', $component),
                required: true,
            ));
        }

        // The one dependency Sheaf's own installer does not resolve: the
        // select's runtime is written against `$rover`, named nowhere in the
        // component's manifest. Not `required`, because a project is rewritten
        // fine without it and WireSheafRuntimes says what is missing.
        if (in_array(self::PRIMITIVE_COMPONENT, Components::closure(ComponentMap::components()), true)
            && ! WireSheafRuntimes::primitiveInstalled($project)) {
            $plan->add(Stage::Dependencies, new RunProcess(
                ['npm', 'install', WireSheafRuntimes::PRIMITIVE],
                sprintf('Installing Sheaf\'s "%s" primitive', WireSheafRuntimes::PRIMITIVE),
                timeout: 600,
            ));
        }

        // After all of those, and unconditionally: the runtimes it imports are
        // files the installs above have not written yet. A no-op when they turn
        // out to be imported already.
        $plan->add(Stage::Write, new WireSheafRuntimes);
    }

    /**
     * `sheaf:init` and the flags this kit's answers imply.
     *
     * Both are one-time decisions baked in at init, which is why the icon answer
     * has to reach this far. Dark mode is not a guess either: every layout the
     * kit ships puts `class="dark"` on the `<html>` element.
     *
     * @return list<string>
     */
    private function initCommand(IconStrategy $strategy): array
    {
        $command = ['php', 'artisan', 'sheaf:init', '--skip-prompts', '--with-dark-mode'];

        if ($strategy === IconStrategy::Phosphor) {
            $command[] = '--with-phosphor';
        }

        return $command;
    }

    /**
     * Sheaf components this project needs and does not already have.
     *
     * The closure of what the map names, not just the map's own list. Sheaf's
     * CLI resolves only the dependencies a component's config declares, and
     * those under-declare: `dropdown` names `icon` alone, while its item writes
     * `<x-ui.kbd>`. So refit asks for every component in the graph by name.
     *
     * @return list<string>
     */
    private function missingComponents(Project $project): array
    {
        $needed = [];

        foreach (Components::closure(ComponentMap::components()) as $component) {
            if (self::hasComponent($project, $component)) {
                continue;
            }

            $needed[] = $component;
        }

        return $needed;
    }

    /**
     * Whether every part of a component Sheaf records is on disk.
     *
     * Public because a task can need a component of its own, which nothing in
     * the migration brings.
     *
     * Sheaf installs a component either as a directory of parts or as a single
     * file, so the component's own tag counts in either shape. The directory
     * alone does not: a half-emptied one would skip the install and leave every
     * view that uses the component unable to render.
     */
    public static function hasComponent(Project $project, string $component): bool
    {
        $base = self::COMPONENT_DIRECTORY.'/'.$component;
        $parts = Components::components()[$component] ?? [''];

        foreach ($parts as $part) {
            $present = $part === ''
                ? $project->exists($base.'.blade.php') || $project->exists($base.'/index.blade.php')
                : $project->exists($base.'/'.$part.'.blade.php');

            if (! $present) {
                return false;
            }
        }

        return true;
    }
}
