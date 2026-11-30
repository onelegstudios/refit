<?php

declare(strict_types=1);

namespace Onelegstudios\Refit\Plan\Actions;

use Onelegstudios\Refit\Blade\Attribute;
use Onelegstudios\Refit\Blade\Edits;
use Onelegstudios\Refit\Blade\Element;
use Onelegstudios\Refit\Blade\Nesting;
use Onelegstudios\Refit\Blade\TagParser;
use Onelegstudios\Refit\Libraries\Vocabulary;
use Onelegstudios\Refit\Plan\Report;
use Onelegstudios\Refit\Project\Project;

/**
 * Put the parts of an application layout that need a signed-in user behind
 * `@auth`, so the shell renders for a guest as well.
 *
 * What to guard is read out of the markup rather than listed here. An element
 * needs a user when its own source dereferences one, or when something it
 * renders does — so the sweep follows a tag into the files that decide what it
 * renders. Each find then grows into its parent only while everything in that
 * parent depends on the user.
 *
 * Where the guarded piece has a log out in it, a way in takes its place in the
 * `@else`. Everything else is guarded with nothing in its place.
 *
 * @see /docs/tasks#let-the-app-layouts-render-for-a-guest
 */
final class GuardSignedInChrome extends BladeSweep
{
    /** Where a layout family's files live, flattened out of their folder or not. */
    private const string LAYOUTS = 'resources/views/layouts/';

    private const string ANONYMOUS = 'x-';

    private const string LIVEWIRE = 'livewire:';

    /** The installer's own prefix on a single-file Livewire component. */
    private const string SINGLE_FILE = '⚡';

    /**
     * The tag families worth following. Flux is here whichever library the
     * project ends on, because Flux is what the kit wrote the chrome in.
     *
     * @var list<string>
     */
    private const array TAGS = ['flux:', self::ANONYMOUS, self::LIVEWIRE];

    /**
     * Reading the signed-in user. Not `auth()->check()`, which is already the
     * question this sweep exists to ask.
     *
     * @var list<string>
     */
    private const array USER = ['auth()->user(', 'Auth::user(', 'auth()->id(', 'Auth::id('];

    /**
     * The tell for a piece of chrome a guest wants a way in instead of.
     *
     * @var list<string>
     */
    private const array SIGN_OUT = ["route('logout')", 'route("logout")'];

    /**
     * The `display` utilities, which do not come across onto the link. A button
     * is laid out as a flex row already, so a `block` on it would leave its own
     * `justify-center` with nothing to centre.
     *
     * `hidden` is a display too, and deliberately not here: {@see self::HIDDEN}.
     *
     * @var list<string>
     */
    private const array DISPLAY = [
        'block',
        'flex',
        'grid',
        'flow-root',
        'inline',
        'inline-block',
        'inline-flex',
        'inline-grid',
        'contents',
    ];

    /** How a button is laid out, which is what a variant is left holding. */
    private const string BUTTON = 'inline-flex';

    /** How a box holding more than one way in is laid out. */
    private const string ROW = 'flex';

    /** What that box gives the ways in: a line of their own, and room between. */
    private const string SPACING = 'items-center gap-2';

    /**
     * What each way in takes of the box they share: an equal part of it. The box
     * is as wide as whatever it stands in, so without this the two sit at the
     * width of their own labels.
     */
    private const string SHARE = 'flex-1';

    /**
     * Not a display this sweep writes. `hidden` is what the kit hides chrome at
     * a breakpoint with, and it is the one class the carry-over exists for.
     */
    private const string HIDDEN = 'hidden';

    /**
     * The button variant for the one of the two ways in to press. The one
     * variant name Flux and Sheaf share, so it survives a target's rename pass.
     * The quiet one beside it is not: {@see Vocabulary::$quietVariant}.
     */
    private const string PROMINENT = 'primary';

    /**
     * The attribute a leading icon goes in, and the one icon attribute Flux and
     * Sheaf spell the same way. Nothing here writes a trailing icon, which they
     * spell differently.
     */
    private const string ICON = 'icon';

    /**
     * What each way in says, as the kit's own welcome page says it. Named rather
     * than inlined because {@see labels()} has to answer for them before
     * anything is written.
     *
     * @var array<string, string>
     */
    private const array LABELS = [
        'login' => 'Log in',
        'register' => 'Register',
    ];

    /**
     * @var list<string>
     */
    private array $guarded = [];

    /**
     * @param  string  $family  the layout family to sweep — the delegating layout's filename, and the folder of variants beside it
     * @param  Vocabulary  $vocabulary  how the library this project is ending on spells its tags
     * @param  array<string, string>  $icons  route name mapped to the icon the chosen set spells it with, empty for a way in that wears none
     * @param  bool  $labels  whether a way in says what it is in words as well
     */
    public function __construct(
        private readonly string $family,
        private readonly Vocabulary $vocabulary,
        private readonly bool $registration = false,
        private readonly array $icons = [],
        private readonly bool $labels = true,
        private readonly TagParser $parser = new TagParser,
        private readonly Nesting $nesting = new Nesting,
    ) {}

    public function describe(): string
    {
        return sprintf('guard  the %s layout chrome that needs a signed-in user', $this->family);
    }

    /**
     * The icons the ways in will wear, for a plan that has to bring the artwork
     * for one of them.
     *
     * @return list<string>
     */
    public function icons(): array
    {
        return array_values($this->icons);
    }

    /**
     * The labels this sweep will write with nothing but words on them, read by
     * the button sweep: these buttons are not in the tree when the plan is
     * built, so a label it is told is coming is one it can bring artwork for.
     *
     * Empty where that sweep has nothing to reach.
     *
     * @return list<string>
     */
    public function labels(): array
    {
        if (! $this->labels || $this->icons !== []) {
            return [];
        }

        return $this->registration
            ? [self::LABELS['login'], self::LABELS['register']]
            : [self::LABELS['login']];
    }

    /**
     * The spans this sweep would put behind `@auth`, in source order. Public
     * because the task answers `appliesTo()` with it.
     *
     * @return list<array{start: int, end: int, class: string|null, signsOut: bool}>
     */
    public function regions(string $source, string $path, Project $project): array
    {
        if (! $this->isLayout($path)) {
            return [];
        }

        $nodes = $this->nodes($source);

        if ($nodes === []) {
            return [];
        }

        /** @var array<string, string> $seen */
        $seen = [];

        /** @var array<int, bool> $needs */
        $needs = [];

        /** @var array<int, bool> $signsOut */
        $signsOut = [];

        foreach ($nodes as $node) {
            $reach = $this->reach($this->span($source, $node), $project, $seen);

            $needs[$node->open->offset] = $this->mentions($reach, self::USER);
            $signsOut[$node->open->offset] = $this->mentions($reach, self::SIGN_OUT);
        }

        $grown = [];

        foreach ($nodes as $node) {
            if ($needs[$node->open->offset] !== true) {
                continue;
            }

            // An element that needs a user only because something inside it
            // does is not a find of its own. That is what stops the sidebar,
            // which holds the user menu, from reading as signed-in chrome.
            $alone = $this->withoutDependents(
                $this->span($source, $node),
                $node->open->offset,
                $node,
                $nodes,
                $needs,
                $source,
            );

            if (! $this->mentions($this->reach($alone, $project, $seen), self::USER)) {
                continue;
            }

            $grown[] = $this->grow($node, $nodes, $needs, $source);
        }

        $regions = [];

        foreach ($this->outermost($grown) as $region) {
            if ($this->guarded($source, $region->open->offset)) {
                continue;
            }

            $class = $region->open->attribute('class');

            $regions[] = [
                'start' => $region->open->offset,
                'end' => $this->ends($source, $region),
                // A bound class is an expression rather than a list of
                // utilities, so it does not come across.
                'class' => $class instanceof Attribute && ! $class->isBound() ? $class->value : null,
                'signsOut' => $signsOut[$region->open->offset] ?? false,
            ];
        }

        return $regions;
    }

    protected function transform(string $source, string $path, Project $project, Report $report): string
    {
        $regions = $this->regions($source, $path, $project);

        if ($regions === []) {
            return $source;
        }

        $edits = new Edits;

        foreach ($regions as $region) {
            $this->guard($edits, $source, $region);
        }

        $this->guarded[] = $path;

        return $edits->apply($source);
    }

    protected function finish(Report $report): void
    {
        if ($this->guarded === []) {
            return;
        }

        $report->note(sprintf(
            'Guests can render %s now. Where a user menu was guarded, %s stands in its place — move it '
            .'or dress it to match the rest of your chrome.',
            implode(', ', $this->guarded),
            $this->registration ? 'a pair of log in and register links' : 'a log in link',
        ));
    }

    /**
     * Is this one of the layouts the family is built from? Read from the path as
     * it stands when the sweep runs, so a folded or renamed layout is still the
     * same family.
     */
    private function isLayout(string $path): bool
    {
        if (! str_starts_with($path, self::LAYOUTS)) {
            return false;
        }

        $name = substr($path, strlen(self::LAYOUTS), -strlen('.blade.php'));

        return $name === $this->family
            || str_starts_with($name, $this->family.'/')
            || str_starts_with($name, $this->family.'-');
    }

    /**
     * Every component tag in the source, paired with its closing tag where it
     * has one, in source order. A self-closing tag stands as an element
     * enclosing nothing.
     *
     * Plain HTML is deliberately absent, which is what makes the growth test
     * honest: a `<div>` a guest needs reads as leftover text rather than as a
     * child that was checked.
     *
     * @return list<Element>
     */
    private function nodes(string $source): array
    {
        $prefixes = $this->prefixes();
        $nodes = $this->nesting->elements($source, $prefixes);

        foreach ($prefixes as $prefix) {
            foreach ($this->parser->parse($source, $prefix) as $tag) {
                if ($tag->selfClosing) {
                    $nodes[] = new Element($tag, $tag->offset + $tag->length);
                }
            }
        }

        usort($nodes, static fn (Element $a, Element $b): int => $a->open->offset <=> $b->open->offset);

        return $nodes;
    }

    /**
     * The tag families to parse, including the target's own where it is not
     * already covered — Sheaf's `x-ui.` is covered by `x-`, and parsing both
     * would find every tag twice.
     *
     * @return list<string>
     */
    private function prefixes(): array
    {
        foreach (self::TAGS as $known) {
            if (str_starts_with($this->vocabulary->prefix, $known)) {
                return self::TAGS;
            }
        }

        return [...self::TAGS, $this->vocabulary->prefix];
    }

    /**
     * The largest piece of chrome around a find that exists only for the
     * signed-in user.
     *
     * @param  list<Element>  $nodes
     * @param  array<int, bool>  $needs
     */
    private function grow(Element $node, array $nodes, array $needs, string $source): Element
    {
        while (true) {
            $parent = $this->parent($node, $nodes);

            if (! $parent instanceof Element || ! $this->onlyFor($parent, $nodes, $needs, $source)) {
                return $node;
            }

            $node = $parent;
        }
    }

    /**
     * The innermost node this one is written inside.
     *
     * @param  list<Element>  $nodes
     */
    private function parent(Element $node, array $nodes): ?Element
    {
        $parent = null;

        foreach ($nodes as $candidate) {
            if (! $candidate->encloses($node)) {
                continue;
            }

            if (! $parent instanceof Element || $candidate->open->offset > $parent->open->offset) {
                $parent = $candidate;
            }
        }

        return $parent;
    }

    /**
     * Is there nothing in this element but chrome for the signed-in user?
     *
     * Asked by blanking the children that need a user and seeing what is left.
     * Whitespace and Blade comments do not count; anything else does.
     *
     * @param  list<Element>  $nodes
     * @param  array<int, bool>  $needs
     */
    private function onlyFor(Element $parent, array $nodes, array $needs, string $source): bool
    {
        if ($parent->open->selfClosing) {
            return false;
        }

        $base = $parent->contentStart();

        $left = $this->withoutDependents(
            substr($source, $base, $parent->closes - $base),
            $base,
            $parent,
            $nodes,
            $needs,
            $source,
        );

        return trim((string) preg_replace('/\{\{--.*?--\}\}/s', '', $left)) === '';
    }

    /**
     * A piece of source with the children that need a user taken out of it.
     *
     * Both of this sweep's questions are asked by subtraction: whether an
     * element holds nothing but signed-in chrome, and whether it asks for the
     * user itself rather than on a descendant's behalf.
     *
     * @param  int  $base  where the text starts in the file, since child offsets are absolute
     * @param  list<Element>  $nodes
     * @param  array<int, bool>  $needs
     */
    private function withoutDependents(string $text, int $base, Element $parent, array $nodes, array $needs, string $source): string
    {
        // Back to front, so each removal leaves the remaining offsets intact.
        foreach (array_reverse($this->children($parent, $nodes)) as $child) {
            if (($needs[$child->open->offset] ?? false) !== true) {
                continue;
            }

            $text = substr_replace(
                $text,
                '',
                $child->open->offset - $base,
                $this->ends($source, $child) - $child->open->offset,
            );
        }

        return $text;
    }

    /**
     * The nodes written directly in this element, rather than inside each other.
     *
     * @param  list<Element>  $nodes
     * @return list<Element>
     */
    private function children(Element $parent, array $nodes): array
    {
        $inside = array_values(array_filter(
            $nodes,
            static fn (Element $node): bool => $parent->encloses($node),
        ));

        return array_values(array_filter(
            $inside,
            static function (Element $node) use ($inside): bool {
                foreach ($inside as $other) {
                    if ($other->encloses($node)) {
                        return false;
                    }
                }

                return true;
            },
        ));
    }

    /**
     * One guard per piece of chrome: a region another region already covers is
     * dropped, and a region two finds grew into is kept once.
     *
     * @param  list<Element>  $regions
     * @return list<Element>
     */
    private function outermost(array $regions): array
    {
        $kept = [];

        foreach ($regions as $region) {
            foreach ($regions as $other) {
                if ($other->encloses($region)) {
                    continue 2;
                }
            }

            $kept[$region->open->offset] = $region;
        }

        ksort($kept);

        return array_values($kept);
    }

    /**
     * Is this offset already inside a guard somebody wrote by hand? Only Blade's
     * own `@auth` and `@guest` count — matching an `@if` to its `@endif` means
     * tracking every other `@if` in the file.
     */
    private function guarded(string $source, int $offset): bool
    {
        $before = substr($source, 0, $offset);

        $opens = (int) preg_match_all('/@(?:auth|guest)\b/', $before);
        $closes = (int) preg_match_all('/@end(?:auth|guest)\b/', $before);

        return $opens > $closes;
    }

    /**
     * Write one guard, with the region's own lines moved in a level.
     *
     * @param  array{start: int, end: int, class: string|null, signsOut: bool}  $region
     */
    private function guard(Edits $edits, string $source, array $region): void
    {
        $length = $region['end'] - $region['start'];
        $body = substr($source, $region['start'], $length);

        // A region sharing a line with something else is left where it is.
        $indent = $this->indent($source, $region['start']);
        $step = $indent === '' ? '' : '    ';
        $inner = $indent.$step;

        $blade = '@auth'."\n".$inner.$this->shift($body, $step);

        if ($region['signsOut']) {
            $blade .= "\n".$indent.'@else'."\n".$inner
                .implode("\n".$inner, $this->waysIn($region['class'], $step));
        }

        $edits->replace($region['start'], $length, $blade."\n".$indent.'@endauth');
    }

    /**
     * A region's lines, each moved in by the level the guard added. The first
     * carries no indentation of its own, the guard standing where it was.
     */
    private function shift(string $body, string $step): string
    {
        if ($step === '') {
            return $body;
        }

        $lines = explode("\n", $body);

        foreach ($lines as $number => $line) {
            if ($number > 0 && trim($line) !== '') {
                $lines[$number] = $step.$line;
            }
        }

        return implode("\n", $lines);
    }

    /**
     * Somewhere for a guest to go, in the tag of the library this project is
     * ending on: a log in link, and a register link beside it where the kit
     * still has registration to offer.
     *
     * Two of them go in a box of their own, because the chrome they replace was
     * one element and its parent laid it out as one. The guarded region's own
     * classes go to whichever element stands where the chrome stood.
     *
     * @see /docs/tasks#the-links-a-guest-gets
     *
     * @return list<string>
     */
    private function waysIn(?string $class, string $step): array
    {
        if (! $this->registration) {
            // A button is a flex row already, so the only display written is
            // the one a variant is holding up.
            return [$this->link('login', self::LABELS['login'], $this->attribute(
                $class === null ? [] : $this->classes($class, self::BUTTON),
            ))];
        }

        $carried = $class === null ? [] : $this->classes($class, self::ROW);

        // Register is the one to press, the way the kit's welcome page has it.
        // Both variants are said outright: no variant means an outline button
        // in Flux and the prominent one in Sheaf.
        return [
            sprintf('<div%s>', $this->attribute(array_merge(
                // A box is a plain element and has to be told how to lay
                // out, unless the kit's own classes already settle it.
                $this->settled($carried) ? [] : [self::ROW],
                $carried,
                [self::SPACING],
            ))),
            $step.$this->link('login', self::LABELS['login'], $this->attribute([self::SHARE]), $this->vocabulary->quietVariant),
            $step.$this->link('register', self::LABELS['register'], $this->attribute([self::SHARE]), self::PROMINENT),
            '</div>',
        ];
    }

    /**
     * One way in, named as the kit's own welcome page names it. Icon names
     * arrive already spelled in the set the run is heading for.
     *
     * An icon-only link takes the label it stands in for as its `aria-label`,
     * or a screen reader is left reading the route.
     */
    private function link(string $route, string $label, string $attribute, ?string $variant = null): string
    {
        $icon = $this->icons[$route] ?? null;
        $variant = $variant === null ? '' : sprintf(' variant="%s"', $variant);

        if ($icon !== null && ! $this->labels) {
            return sprintf(
                '<%1$sbutton :href="route(\'%2$s\')" %3$s="%4$s" :aria-label="__(\'%5$s\')"%6$s%7$s />',
                $this->vocabulary->prefix,
                $route,
                self::ICON,
                $icon,
                $label,
                $variant,
                $attribute,
            );
        }

        return sprintf(
            '<%1$sbutton :href="route(\'%2$s\')"%3$s%4$s%5$s>{{ __(\'%6$s\') }}</%1$sbutton>',
            $this->vocabulary->prefix,
            $route,
            $icon === null ? '' : sprintf(' %s="%s"', self::ICON, $icon),
            $variant,
            $attribute,
            $label,
        );
    }

    /**
     * A `class` attribute, or nothing where there is nothing to say.
     *
     * @param  list<string>  $classes
     */
    private function attribute(array $classes): string
    {
        return $classes === [] ? '' : sprintf(' class="%s"', implode(' ', $classes));
    }

    /**
     * A class list as the element standing in can wear it: every class the kit
     * wrote, less the display it set.
     *
     * @return list<string>
     */
    private function classes(string $class, string $display): array
    {
        $tokens = preg_split('/\s+/', trim($class), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $carried = [];

        foreach ($tokens as $token) {
            [$variant, $utility] = $this->split($token);

            if (! in_array($utility, self::DISPLAY, true)) {
                $carried[] = $token;

                continue;
            }

            // A display behind a variant is still holding something up: the
            // `lg:block` beside a `hidden` is what lifts it from `lg`. So the
            // variant keeps its breakpoint and takes the new display, while a
            // display standing on its own goes.
            if ($variant !== '') {
                $carried[] = $variant.$display;
            }
        }

        return $carried;
    }

    /**
     * Whether a class list already says how the element displays.
     *
     * Only a display standing on its own counts. Two bare display utilities in
     * one layer leave the stylesheet's order to decide which wins; one behind a
     * variant settles nothing, since it applies at that breakpoint alone.
     *
     * @param  list<string>  $tokens
     */
    private function settled(array $tokens): bool
    {
        foreach ($tokens as $token) {
            [$variant, $utility] = $this->split($token);

            if ($variant !== '') {
                continue;
            }

            if ($utility === self::HIDDEN || in_array($utility, self::DISPLAY, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * A class split into its variant and its utility. Everything up to the last
     * colon is the variant, and it stays whatever happens to the utility.
     *
     * @return array{string, string}
     */
    private function split(string $token): array
    {
        $cut = strrpos($token, ':');

        return $cut === false
            ? ['', $token]
            : [substr($token, 0, $cut + 1), substr($token, $cut + 1)];
    }

    /**
     * A node's source, opening tag to closing tag.
     */
    private function span(string $source, Element $node): string
    {
        return substr($source, $node->open->offset, $this->ends($source, $node) - $node->open->offset);
    }

    /** The offset just past a node, which {@see Element} carries as the `<` of its closing tag. */
    private function ends(string $source, Element $node): int
    {
        if ($node->open->selfClosing) {
            return $node->closes;
        }

        $end = strpos($source, '>', $node->closes);

        return $end === false ? $node->closes : $end + 1;
    }

    /**
     * A span's own source, plus the source of everything it renders.
     *
     * @param  array<string, string>  $seen  resolved files, which is both the memo and the cycle guard
     */
    private function reach(string $source, Project $project, array &$seen): string
    {
        $text = $source;

        foreach ($this->prefixes() as $prefix) {
            foreach ($this->parser->parse($source, $prefix) as $tag) {
                foreach ($this->sources($tag->name, $project) as $file) {
                    if (! array_key_exists($file, $seen)) {
                        // Seeded empty ahead of the recursion, so a
                        // self-rendering component is read once.
                        $seen[$file] = '';
                        $seen[$file] = $this->reach($project->get($file), $project, $seen);
                    }

                    $text .= $seen[$file];
                }
            }
        }

        return $text;
    }

    /**
     * Every file that decides what one tag renders, as project-relative paths.
     *
     * @return list<string>
     */
    private function sources(string $name, Project $project): array
    {
        if (str_starts_with($name, self::LIVEWIRE)) {
            return $this->livewire(substr($name, strlen(self::LIVEWIRE)), $project);
        }

        if (! str_starts_with($name, self::ANONYMOUS)) {
            return [];
        }

        $component = substr($name, strlen(self::ANONYMOUS));

        // Blade's slot syntax is not a component, and a namespaced view such
        // as `x-layouts::app` resolves outside the component directory.
        if ($component === '' || str_contains($component, '::') || str_starts_with($component, 'slot')) {
            return [];
        }

        return $this->existing($project, [
            'resources/views/components/'.str_replace('.', '/', $component).'.blade.php',
        ]);
    }

    /**
     * The files behind a Livewire tag, in either of the styles the kit ships. A
     * class component may read the user in its class rather than in its Blade,
     * so both are read.
     *
     * @return list<string>
     */
    private function livewire(string $component, Project $project): array
    {
        $component = str_replace(['::', '.'], '/', $component);
        $cut = strrpos($component, '/');
        $folder = $cut === false ? '' : substr($component, 0, $cut + 1);
        $file = substr($component, strlen($folder));

        $found = $this->existing($project, [
            'resources/views/components/'.$folder.self::SINGLE_FILE.$file.'.blade.php',
            // A view namespace reads as the folder it was registered from,
            // which is how `<livewire:pages::settings.profile />` is found.
            'resources/views/'.$folder.self::SINGLE_FILE.$file.'.blade.php',
            'resources/views/livewire/'.$component.'.blade.php',
            'app/Livewire/'.$this->studly($component).'.php',
        ]);

        return $found === [] ? $this->byFilename($file, $project) : $found;
    }

    /**
     * A single-file component found by its filename, wherever it sits. The `⚡`
     * is the installer's rather than a name anybody writes, so matching on it
     * follows a component another task has already moved.
     *
     * @return list<string>
     */
    private function byFilename(string $file, Project $project): array
    {
        $name = self::SINGLE_FILE.$file.'.blade.php';

        return array_values(array_filter(
            $project->blades(),
            static fn (string $path): bool => basename($path) === $name,
        ));
    }

    /**
     * A component name as Livewire would have named the class for it.
     */
    private function studly(string $component): string
    {
        return implode('/', array_map(
            static fn (string $part): string => str_replace(' ', '', ucwords(str_replace('-', ' ', $part))),
            explode('/', $component),
        ));
    }

    /**
     * @param  list<string>  $candidates
     * @return list<string>
     */
    private function existing(Project $project, array $candidates): array
    {
        return array_values(array_filter(
            $candidates,
            static fn (string $path): bool => $project->exists($path),
        ));
    }

    /**
     * @param  list<string>  $needles
     */
    private function mentions(string $source, array $needles): bool
    {
        foreach ($needles as $needle) {
            if (str_contains($source, $needle)) {
                return true;
            }
        }

        return false;
    }
}
