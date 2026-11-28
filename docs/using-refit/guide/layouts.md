---
title: Layouts
description: The two app shells and three auth layouts the kit ships, and choosing between them.
order: 4
---

# Layouts

A fresh Livewire kit ships five layouts and renders two of them.

```
resources/views/layouts/
├── app.blade.php          ← renders <x-layouts::app.sidebar>
├── app/
│   ├── header.blade.php
│   └── sidebar.blade.php
├── auth.blade.php         ← renders <x-layouts::auth.simple>
└── auth/
    ├── card.blade.php
    ├── simple.blade.php
    └── split.blade.php
```

Each family works the same way. Every view names the family — `layouts.app`,
`layouts.auth` — and that file is a wrapper that renders exactly one of the
variants in the folder beside it:

```blade
<x-layouts::app.sidebar :title="$title ?? null">
    <flux:main>
        {{ $slot }}
    </flux:main>
</x-layouts::app.sidebar>
```

So the application you were handed is one tag away from a different-looking
application, and the tag is the kit's choice rather than yours. That is the
question refit asks.

## The question

It comes after [icons](/docs/using-refit/guide/icons) and before the
[task list](/docs/using-refit/guide/tasks), one question per family:

> **Which layout should the signed-in pages use?**
>
> - Sidebar — navigation down the left, collapsing to a drawer on mobile
> - Header — navigation across the top, in a bar the width of the content

> **Which layout should the login and registration pages use?**
>
> - Simple — the form centred on the page, with the logo above it
> - Card — the form centred in a bordered card
> - Split — the form beside a dark panel with an inspiring quote

The layout you are already rendering is the default, so pressing enter twice
keeps what the kit gave you. A family with only one layout left in its folder is
not asked about — there is nothing to choose between — and neither is one whose
wrapper renders something refit cannot read as one of the family's variants.

Asked up front rather than offered as a task, for the same reason
[Flux Pro](/docs/using-refit/guide/libraries#flux-pro) is: it decides what the
project *is* before anything is planned, and the plan after it reads the answer.

## What changes

The wrapper, and nothing else:

```
Write
  edit   resources/views/layouts/app.blade.php — render <x-layouts::app.header> instead of <x-layouts::app.sidebar>
  edit   resources/views/layouts/app.blade.php — cap <flux:main> at the content width, to line up with the header bar
  edit   resources/views/layouts/auth.blade.php — render <x-layouts::auth.split> instead of <x-layouts::auth.simple>
```

Every variant takes the same slot and the wrapper passes the same attributes
through either way, so switching shells really is a rename of one tag and its
closing form. Answer with the layout you already render and nothing is planned
at all.

The second line is the one addition. The header layout's top bar is a Flux
`container`, which centres it and caps it at the content width; the sidebar
layout's is not, because a sidebar does the capping. The `<flux:main>` the
wrapper puts the slot in has to agree with whichever bar is above it, or the page
runs out to the window edges under a bar that stops well short of them. Choosing
the sidebar layout on a project that had been containing its main takes the
attribute off again.

That line is skipped on a project [moving to Sheaf](/docs/using-refit/guide/libraries).
Sheaf's main is a grid area of its own layout component rather than a wrapper
around the slot, so the migration takes the element out of the wrapper
altogether and the layout it writes handles its own width.

## What does not change

The layouts you did not choose stay exactly where they are. Choosing is all this
question does, which leaves the two layout tasks to do what they always did:

- [Delete the layouts the kit does not render](/docs/using-refit/guide/tasks#delete-the-layouts-the-kit-does-not-render)
  keeps the layout the run is going to render and deletes the rest — so picking a
  new shell and this task together deletes the ones you turned down, not the one
  you just chose.
- [Flatten the layout folders](/docs/using-refit/guide/tasks#flatten-the-layout-folders)
  folds the chosen layout into the wrapper and moves the others up beside it.

Pick a new shell and both tasks, and you end with one file: the layout you chose,
with the wrapper's `<flux:main>` standing where its `{{ $slot }}` was.

## Without prompts

`--answers` takes an object under `layouts`, keyed by family:

```bash
php artisan refit --answers='{"layouts":{"app":"header","auth":"split"},"tasks":["single-layout"]}'
```

A family left out keeps the layout it renders now, and so does one answered with
a layout the kit does not have — refit reads the wrapper rather than honouring an
answer it cannot carry out. The layouts on offer are the files in the folder, so
a variant of your own is asked about and answerable by its own filename.
