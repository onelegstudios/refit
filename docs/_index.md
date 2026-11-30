---
title: Refit
description: One-time scaffolding for Laravel's Livewire starter kit.
order: 1
---

# Refit

Refit is a dev-only Laravel package that customises a freshly installed Livewire
starter kit.

One interactive command picks a component library, an icon set and a list of
structural tasks, shows you exactly what it intends to change, and applies it.

```bash
composer require --dev onelegstudios/refit
php artisan refit
```

> [!IMPORTANT]
> Refit is one-time scaffolding. It rewrites files in place, the changes are
> one-way, and it offers to remove itself when it is done.

## What it does

**Picks the component library.** The kit ships Flux, so the first question is
whether to stay on it — adding Flux Pro if you want it — or hand every view over
to Sheaf UI and take Flux out. See [Libraries](/docs/libraries).

**Settles the icon question.** A fresh kit speaks Heroicons _and_ Lucide at once.
Refit can take you to one set, and which sets it offers is the library's call:
Heroicons or Lucide on Flux, Heroicons or Phosphor on Sheaf. The icons a library
draws from inside its own components are translated along with your views.
See [Icons](/docs/icons).

**Chooses the layouts.** The kit ships two app shells and three auth layouts and
renders one of each. Refit asks which you want and points the wrappers at it.
See [Layouts](/docs/layouts).

**Runs structural tasks.** The changes beyond that are a list you tick:
structural moves, features the kit does not ship, appearance tweaks, deletions.
Partials become components, loose components get sorted into folders, the layouts
nothing renders go. Nothing on the list is mandatory, and only tasks that fit
your kit and your library are offered at all. See [Tasks](/docs/tasks).

**Shows you the plan first.** Nothing touches disk until you have read the list
of changes and agreed to it. See [The refit command](/docs/the-refit-command).

**Reports what it could not do.** An icon with no translation, or an `@include`
that passes data, is named along with the file it is in. Nothing is silently
guessed at. See [Troubleshooting](/docs/reference/troubleshooting).

## Where to go next

New here? Start with [Getting started](/docs/getting-started).

Reading through? The pages follow a run, in the order the command asks:
[The refit command](/docs/the-refit-command), [Libraries](/docs/libraries),
[Icons](/docs/icons), [Layouts](/docs/layouts), [Tasks](/docs/tasks), and
[Writing your own task](/docs/custom-tasks).

Looking something up? [Reference](/docs/reference) collects the configuration
file, the starter kits refit knows, and what every warning means.

Working _on_ refit? [Development](/docs/development) covers the architecture, the
icon pipeline, and the test suite.

## Requirements

|             | Version                                                                                                   |
| ----------- | --------------------------------------------------------------------------------------------------------- |
| PHP         | 8.3, 8.4 or 8.5                                                                                           |
| Laravel     | 13                                                                                                        |
| Starter kit | Livewire + Flux, any `laravel new` variation — see [Supported starter kits](/docs/reference/starter-kits) |
