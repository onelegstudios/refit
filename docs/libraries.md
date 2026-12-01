---
title: Libraries
description: Keeping Flux, or replacing it with Sheaf UI.
order: 4
---

# Libraries

The first thing refit asks is where you want to end up:

```
 Which component library should this project end up on?
 ❯ Flux — keep the library the kit ships
   Sheaf UI — replace Flux entirely
```

What each one does is shown under the list as you move onto it.

It is asked first because it decides what everything after it means. The icon
question is different for each library, and one of the cleanup tasks only makes
sense if you are staying put.

The starter kit ships Flux, so Flux is always the *source*. A library is
somewhere a project can end up, and each one carries its own translation from
Flux.

## Flux

Keeping Flux changes no components at all. You get the
[icon question](/docs/icons) and whichever [tasks](/docs/tasks) you pick.

This is the default, and `--answers` treats a missing `library` key as Flux.

### Flux Pro

Staying on Flux adds one question, asked only when the project does not have the
paid tier already:

```
 Add Flux Pro to this project?
 A paid licence. Refit adds Flux's Composer repository and requires livewire/flux-pro.
```

Flux Pro is a licensed package in a private Composer repository, so it is never
part of what `laravel new` installs. Answering yes puts up to three steps in the
`Dependencies` stage, each skipped once it has been taken:

| Step | When |
|---|---|
| `composer config --auth http-basic.composer.fluxui.dev <email> <key>` | Only when Composer does not already hold a licence for Flux's repository |
| `composer config repositories.flux-pro composer https://composer.fluxui.dev` | Only when `composer.json` does not name the repository |
| `composer require livewire/flux-pro` | Always |

That is what `php artisan flux:activate` does, asked as part of the plan rather
than as a command of its own. Refit runs the three commands itself because
`flux:activate` prompts and then hands its terminal to Composer, and every step
of a run has to be a line you can read before you agree to it.

**You are only asked for a licence when Composer has none.** Refit looks in
`COMPOSER_AUTH`, the project's `auth.json`, and Composer's home directory — the
same three places in the same order Composer does. If you have activated Flux
before, anywhere on the machine, the package is the only thing missing.

The key is read with a hidden prompt and redacted everywhere refit writes the
command down: the plan you confirm, the line echoed as it runs, and
`REFIT-NOTES.md`.

```
run    composer config --auth http-basic.composer.fluxui.dev you@example.com ******** (Storing your Flux licence in auth.json)
```

Composer puts it in the project's `auth.json`, which the kit's `.gitignore`
already covers.

None of the three steps is required. Nothing else in the plan rewrites a view
onto a Pro component, so a mistyped licence costs you the upgrade rather than the
run. The failure is reported at the end with the command to run by hand, and the
rest of your answers are applied.

Answering yes also takes
[the `@source` cleanup](/docs/tasks#remove-the-flux-pro-source-line-from-appcss)
off the task list, since that line stops being dead weight the moment the
licensed stubs are on their way in.

## Sheaf UI

Choosing Sheaf rewrites every view onto [Sheaf's components](https://sheafui.dev)
and takes Flux out.

When it finishes there is no `<flux:*>` tag anywhere in `resources/views`, no
`resources/views/flux` directory, and nothing left but the Composer package —
which refit tells you to remove rather than removing for you.

### What a Sheaf run does

Four stages, every step of them in the plan you confirm before anything runs:

| Stage | What happens |
|---|---|
| Dependencies | `composer require sheaf/cli`, `php artisan sheaf:init`, `php artisan sheaf:install <component>`, `npm install @sheaf/rover` — each skipped if already done |
| Write | The chrome files, rewritten from refit's Sheaf stubs, and `app.css`'s imports put back in order |
| Reconcile | The overlays are reshaped, then every remaining tag and attribute is mapped |
| Format | `pint --dirty`, as always |

What that asks of you is short:

- **You do not need to install Sheaf first.** Refit runs Sheaf's own CLI, and
  skips whatever you have already run yourself.
- **Three chrome files are rewritten from stubs** rather than renamed, so
  whatever you had customised in them is in your git history rather than in the
  new files. This is the main reason refit insists on a clean tree.
- **A dependency step that fails stops the run** with nothing rewritten. Fix it
  and run refit again.
- **Nothing is guessed.** A tag Sheaf has no answer for is left exactly as it
  was and named in `REFIT-NOTES.md`. For a stock kit that list is empty.
- **Two commands afterwards are yours**: `composer remove livewire/flux` and
  `npm run build`. The build is not optional.

That is enough to run it. The rest of this section is the reasoning: what the
dependency stage installs and why, and the places where a Sheaf view is more
than a renamed Flux one.

### What gets installed

Sheaf is a copy-paste library: its CLI writes component source into your
application, and that code is then yours. Refit runs that CLI rather than
reimplementing it, and every command it runs is a line in the plan you confirm,
so nothing is installed behind your back.

If you would rather do it yourself, run those commands first and refit will find
them done. It leaves alone any component already sitting in
`resources/views/components/ui`, so anything you have customised stays
customised.

#### Why the plan installs more components than your views mention

Sheaf's components are not self-contained. A dropdown item renders
`<x-ui.button.abstract>` for its own row, `<x-ui.icon>` for the glyph beside the
label, and `<x-ui.kbd>` around a `shortcut` when the item is given one — the key
cap in "Settings ⌘S". So installing the dropdown means installing `button`,
`icon` and `kbd` too, and whatever those reach for in turn. The plan names every
component in that chain, which is more than the tags in your views do.

Sheaf's CLI resolves part of this itself, from the dependencies each component's
config declares. But those declare less than the component renders: the
dropdown's config names `icon` and nothing else, though its item cannot draw a
single row without the button. Install it through the CLI and the first dropdown
you open dies on a component that was never installed. The dropdown is the one
this kit lands on, but it is not the only component with a gap like that.

So refit does not lean on that resolution. It keeps its own record of what each
component's source really reaches for, follows it to the end, and installs
everything in the result by name.

`field`, `label` and `error` are there for the opposite reason: no Flux tag
becomes any of them, but refit writes all three itself, around every control it
[labels](#form-labels-and-errors).

#### The modal and the select are half JavaScript

Both are Blade *and* JavaScript, and `sheaf:install` writes both halves: the
Blade into `resources/views/components/ui`, the JavaScript into `resources/js`.
Only the Blade half lands somewhere Laravel finds on its own. JavaScript has to
be imported from your entrypoint, and the one import an install ever writes is
the one `sheaf:init` writes for its own `theme.js` — so the rest sits on disk,
outside the bundle, defining nothing.

The modal's half is an Alpine magic in `globals/modals.js`. The select's is the
`Alpine.data()` its own markup names, in `components/select.js`. Either way the
components render and the build passes; it breaks when the browser reaches an
expression naming something that was never defined. For the modal that is a
click, on "Enable 2FA" or "Delete account". For the select it is the `x-data`
itself, so every select is a box that will not open.

Refit imports both directories from your entrypoint, whatever they happen to
hold, because a file in either is by definition something the page wants loaded
once.

`@sheaf/rover` is the npm half of the same gap. Sheaf's select drives its option
list through a `$rover` plugin published separately, and the component's manifest
declares no dependency on it — so the component is complete on disk and the
control cannot open. Refit installs the package and registers the plugin ahead of
the runtime that reads it.

If that install fails you keep a working migration and a note saying what to run.
The select is the only thing waiting on it.

#### What `sheaf:init` is passed

`sheaf:init` is a one-time setup, and refit passes the flags your answers imply:

- `--with-dark-mode`, because every layout the kit ships puts `class="dark"` on
  the `<html>` element.
- `--with-phosphor` when you asked for [Phosphor icons](/docs/icons).

It leaves one thing behind that refit puts right. `sheaf:init` prepends its
`@import './theme.css';` to the *top* of `resources/css/app.css`, above
`@import 'tailwindcss'`, which moves the point at which Tailwind can open
`@layer theme`.

Unlayered declarations beat layered ones whatever the order, so every
`.dark { --color-* }` override quietly stops applying. The logo is where you see
it: the kit's mark is `dark:text-black` on a tile that is only white in dark mode
because of one of those overrides, so it goes black on a tile that stayed dark.

Refit moves the import below Tailwind's, and skips the step when your stylesheet
already has them in that order.

### If a dependency step fails

The run stops, and nothing is rewritten.

This stage installs what every later step rewrites your views *onto*, so carrying
on would point an entire application at components that are not there. Being
offline, or a Pro component wanting `php artisan sheaf:login` first, both land
here.

Fix it and run refit again. The plan is rebuilt from scratch each time, so the
steps that did work are simply skipped.

A component counts as installed only when every file Sheaf installs for it is on
disk, not just its folder. A folder with files missing is installed again with
`--force`, because Sheaf's own "already exists" question cannot be answered
without a terminal. That overwrites whatever parts of the component are still
there.

`npm install @sheaf/rover` is the one step that does not stop the run. Nothing is
rewritten onto it, so a failure there is a warning in the notes and a select that
will not open.

### The parts that move rather than rename

Most of the migration is a rename: `<flux:button>` becomes `<x-ui.button>` and
its attributes carry across as they are. The sections below are the rest — the
places where Sheaf needs the markup moved, wrapped, split into three tags, or
rewritten in PHP instead.

They are worth reading before you review the diff, because they are the parts
that will look like more than a rename. The full reasoning for each is in
[Component mapping](/docs/development/internals/component-mapping).

#### The chrome is rewritten from stubs

Flux's sidebar is a root element. Sheaf's is a grid area of an `<x-ui.layout>`,
and the variant decides where its siblings go. No sequence of renames produces
either nesting, so three files are written from stubs instead:

- `resources/views/layouts/app/sidebar.blade.php`
- `resources/views/layouts/app/header.blade.php`
- `resources/views/components/desktop-user-menu.blade.php`

The stubs are built entirely from components Sheaf ships. Because they render the
main themselves, refit also drops the `<flux:main>` from
`layouts/app.blade.php` — two of them would put a full-height scrolling box
inside a full-height scrolling box.

The stubs carry a number of load-bearing classes that look like noise in a diff:
the main's own height and padding, the sidebar's border and tint, the user menu
dressed as a nav row rather than a button, and the team switcher placed in a
navlist of its own for the gutter. Each is covered in
[Component mapping](/docs/development/internals/component-mapping#the-chrome-stubs-carry-classes-the-components-do-not).

#### Refit edits three of Sheaf's own components

A later `sheaf:install` puts the original behaviour back, so these are worth
knowing about:

| Component | Change |
|---|---|
| `navlist.item`, `navbar.item` | A size class added without the escaping that stopped the original from naming any rule. Without it, a Phosphor glyph lays out at zero width |
| `navlist` collapse rules | Re-keyed onto the sidebar, so collapsing it no longer strips the labels off the settings sub-navigation out in the main column |
| `ui.icon` | Its own text colour removed, so an icon inherits the colour around it the way it did under Flux |

#### Overlays

| What | Change |
|---|---|
| Dropdown trigger | Flux takes it as the first child; Sheaf as `<x-slot:button>`. Refit wraps it |
| Dropdown placement | `position="bottom"` and `align="end"` merge into `position="bottom-end"`. Left alone, every menu opens centred on its trigger |
| Dropdown menu contents | Sheaf renders a panel as a three-column grid. Refit places everything Sheaf does not ship a place for, or those rows render in the first column |
| Dropdowns in the sidebar | Get `portal` and a `z-[100]!`, or the panel is either clipped by the sidebar or painted behind it |
| Tooltip trigger | Becomes `<x-slot:trigger>`, and `content` becomes a child. Left alone the team pages die on `Undefined variable $trigger` |
| Modal close buttons | Become a call to `$data.close()`. Sheaf's `close-modal` event only fires for an event carrying its own id |
| Modal open buttons | `<x-ui.modal.trigger>` opens by id on its own, so the kit's `x-on:click` dispatch comes off |
| Modal widths | `class="max-w-lg"` becomes `width="lg"`. Sheaf puts `class` on a wrapper the dialog is teleported out of |

The kit also closes its modals from PHP, and Livewire's named argument has to
change with the event: `name:` becomes `id:`. Left alone the invitation sends, the
toast appears, the list updates and the dialog stays open on top of it.

A placement or a `:class` bound to an expression is left alone and named in the
notes.

#### Text and headings

| What | Change |
|---|---|
| Heading levels | `level="1"` becomes the matching `h1`–`h6` name |
| Heading sizes | Flux's `lg` is `text-base`, Sheaf's is `text-xl`. Refit writes Flux's own default out before the rename and translates with the rest |
| Text alignment | The kit's wrapping `text-center` is restated on the tag as `text-center!`, because Sheaf's text declares `text-start` |
| Text contrast | Flux draws `text` muted and Sheaf draws it primary, so refit restates the contrast as `opacity-75` (`opacity-50` for Flux's `subtle`). The kit's own `text-zinc-500` pairs come off at the same time |
| Callout headings | Flux's heading attribute becomes a child, because Sheaf's alert only reads the child. Left alone, a rejected two-factor code is an empty red box |
| Subtle separators | `variant="subtle"` becomes the classes that paint Flux's fainter line, which Sheaf's separator does not read |

A heading level bound to an expression is reported instead.

#### Buttons, badges and items

| What | Change |
|---|---|
| Button contents | Sheaf wraps the slot in a span, so anything richer than a word falls into block flow. Refit takes the wrapper out, or the team switcher's icon, name and chevron stack into three lines |
| Button icon weights | `icon:variant` becomes `iconVariant`, plus `iconClasses="size-4!"` where Sheaf draws an outline icon a step larger than Flux did. Nav items keep `icon:variant`; elsewhere it is removed |
| Badge weight | Every badge that named no variant gets `variant="outline"`, Sheaf's nearest tint to Flux's default chip |
| Badge shape | `rounded` becomes `pill`, and the older `variant="pill"` is rewritten to `rounded` first |
| Item labels | Flux reads a nav item's text from its slot; Sheaf renders `{{ $label }}`. Refit moves the contents onto the tag, keeping `__()` as a call |
| Segmented controls | Refit states `direction` and `indicator` as well, or the appearance control renders as a narrow column of dotted rows |
| The nav item you are on | `current` becomes `active`. Sheaf's URL-equality fallback hides this on exact-match links and gets the settings sidebar's `teams.*` wrong |
| Password reveal | `viewable` becomes `revealable`, or all ten password fields lose their eye |

An item slot holding more than a label is left alone and reported. A dropdown
group holding items rather than a heading is left exactly as it was.

#### One brand, not two

Flux ships `flux:brand` for a header and `flux:sidebar.brand` for a sidebar, so
the kit's logo component takes a `sidebar` prop and writes the brand out twice.

Sheaf ships one brand, so refit takes the conditional and the prop out and keeps
one. The logo's accent-tile classes move onto an element inside the slot, because
Sheaf's brand renders the slot bare — left alone the mark keeps its
`text-white dark:text-black` with nothing behind it.

#### Form labels and errors

Flux's input is the label, the control, the spacing and the validation message in
one tag. Sheaf splits those apart, and nothing complains when a label arrives on
a control with no prop for it.

So refit lifts the label out of the tag and writes a field around the control:

```blade
<x-ui.field>
    <x-ui.label :text="__('Email address')" />
    <x-ui.input name="email" type="email" required />
    <x-ui.error name="email" />
</x-ui.field>
```

The label's value moves verbatim, so `__()` stays a call. `label:sr-only` becomes
`class="sr-only"` on the label.

The error is keyed the way Flux keyed it — the control's `name`, or the Livewire
property it binds — and left out entirely when the control has neither.

Left alone, the plainest kit comes out with twenty unlabelled boxes across eleven
files, rejecting you without saying why.

A control you have already put in your own field gets the label alone. The
checkbox is not part of this at all: Sheaf's renders the label it is handed.

#### Toasts

A toast has two halves, and only one of them is markup. The rename gets the
container right, but the kit raises its toasts from PHP:

```php
Flux::toast(variant: 'success', text: __('Profile updated.'));
```

That dispatches a Livewire event only Flux answers. Sheaf's toast listens for a
browser `notify` event, so left alone the call still succeeds and nothing appears.

```php
$this->dispatch('notify', type: 'success', content: __('Profile updated.'));
```

`variant` becomes `type`, `text` becomes `content`, and `duration` carries across
unchanged. Flux's `danger` is Sheaf's `error`. A toast with no variant is left
without a `type`, which is Sheaf's `info`.

The `use Flux\Flux;` import goes once the file has stopped naming the class.

Volt keeps a component's PHP inside the view and `app/Livewire` holds the rest,
so both are rewritten. This is the only thing in refit that reads application PHP
outside `resources/views`.

A `Flux::toast()` somewhere with no `$this` to dispatch from — a controller, an
action class — is named in the notes and left. The fix there is Sheaf's flashed
form:

```php
session()->flash('notify', ['type' => 'success', 'content' => 'Signed out.']);
```

Three things Sheaf's toast has no room for are dropped and named in the notes: a
`heading`, a `link`, and a `position`. A call refit cannot read with confidence —
a variant held in a variable, more arguments than `Flux::toast()` has parameters
— is left exactly as it was.

> [!NOTE]
> Positional calls are read against the signature,
> `toast($text, $heading, $duration, $variant, $position, $link)`. Flux's own
> documentation lists those six in a different order, heading before text. The
> signature is the one refit follows.

#### Light and dark

The kit switches appearance through Flux's `$flux` Alpine magic, so the rename
would leave it pointing at something the package took with it. Sheaf writes the
same feature as a `$theme` magic, so refit moves the bindings across:

| Flux | Sheaf |
|---|---|
| `$flux.appearance` | `$theme.storedTheme` |
| `$flux.dark` | `$theme.isResolvedToDark` |

The appearance page's segmented control also gets a `change` listener calling
`$theme.setTheme()` — the only call that persists the choice and repaints the
page. Left alone, the three buttons render, highlight, and change nothing.

Anything else naming `$flux` is left verbatim and named in `REFIT-NOTES.md`,
because each has its own Sheaf answer and refit will not guess which. The PHP
`Flux::toast()` is the exception.

**Refit also writes a small script into your head.** Every layout the kit ships
hardcodes `<html class="dark">` and lets JavaScript correct it. Flux corrected it
in time with `@fluxAppearance`, an inline synchronous script. Sheaf's `theme.js`
arrives through `@vite` as a deferred module, so it runs after the first paint and
the page comes up dark and snaps to light.

So refit puts the pre-paint half back, above your `@vite` call, reading the same
`theme` key with the same `system` default and the same media query as Sheaf's own
runtime. **If you change one, change both.**

It goes into whichever file writes your head, found when the tree has settled, so
promoting `partials/head` to a component moves it along with everything else.

The script resolves the theme twice. `wire:navigate` copies the incoming
document's `<html>` attributes onto the live one, so `class="dark"` is written
back every time the reader clicks a link. The script therefore listens for
`livewire:navigated` as well; without that, choosing light survives exactly until
you navigate.

> [!NOTE]
> `npm run dev` shows a second, unrelated flicker: the Vite dev server injects CSS
> through JavaScript rather than as a blocking stylesheet, so every load flashes
> unstyled first. `npm run build` is where you check the real thing.

### What Sheaf has no answer for

Refit never guesses. A tag with no Sheaf equivalent is left exactly as it was and
named in [`REFIT-NOTES.md`](/docs/reference/troubleshooting) along with the files
it is still in.

For a stock kit that list is empty, because every one of them lives in a chrome
file that gets rewritten from a stub. They surface if you have moved that markup
somewhere unusual:

| Tag | Why |
|---|---|
| `flux:profile`, `flux:sidebar.profile` | Sheaf ships no profile component — the sidebar footer is ordinary markup |
| `flux:sidebar.header` | Sheaf's sidebar takes its header through `<x-slot:brand>` |
| `flux:sidebar.collapse` | Sheaf uses `<x-ui.sidebar.toggle>` instead |
| `flux:spacer` | Inside a sidebar this is `<x-ui.sidebar.push>`; elsewhere it has no counterpart |

### Afterwards

```bash
composer remove livewire/flux
npm run build
```

The build is not optional. The migration writes utilities the old stylesheet has
never seen — `text-center!` and `opacity-75` among them — so a stale build renders
the new markup with half its classes missing.

Then walk the app. Login, register, the two-factor setup modal, settings, and the
sidebar both collapsed and on mobile is where the mapping is most likely to show a
seam.

## Leaving a library

Choosing a target other than Flux is choosing to remove Flux. There is no
separate question and no task to tick — what outlives the tags comes out in the
same run:

- the Tailwind `@source` lines in `resources/css/app.css` pointing into Flux's
  vendor stubs, and the `flux.css` import above them
- the `@fluxAppearance` and `@fluxScripts` directives, which fatal once the
  package is gone
- `resources/views/flux`, a directory that exists only to intercept Flux's own
  resolution

All of it is listed in the plan you confirm.

The Composer package itself is not removed. Refit prints the line instead, the
same way it does for its own uninstall:

```bash
composer remove livewire/flux
```

## Running without prompts

```bash
php artisan refit --answers='{"library":"sheaf","icons":"heroicons"}'
```

An unknown library key fails the run and lists the registered ones rather than
falling back to a default you did not ask for.

## Adding your own

A library is a class implementing `Onelegstudios\Refit\Contracts\Library`,
registered the same way tasks are — in `config/refit.php`, or from a service
provider with `Refit::library(new YourLibrary)`.

See [Component mapping](/docs/development/internals/component-mapping) for what
the contract asks of you.
