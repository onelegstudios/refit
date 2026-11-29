---
title: The refit command
description: The five stages of a run, the options, and the checks that stop one.
order: 1
---

# The refit command

```bash
php artisan refit
```

The command runs in five stages — **detect, ask, plan, confirm, apply**. Nothing
touches disk until you have seen the plan and agreed to it.

| Option | What it does |
|---|---|
| `--dry-run` | Print the plan and exit without changing anything |
| `--force` | Run even though the git working tree is dirty, or there is no repository |
| `--answers=` | JSON answers, for a run with no prompts |

## Detect

Refit probes the filesystem rather than asking you what you installed. Every
signal is a file that either survived `install:features` or did not:

| Signal | Read from |
|---|---|
| Component style | `app/Livewire/Settings` — only the class-component variant ships it |
| Teams | `app/Models/Team.php` |
| WorkOS AuthKit | `laravel/workos` in `composer.json` |
| Passkeys | `resources/js/passkeys.js` |
| Two-factor, registration | The kit's auth views, under either component style |
| Flux Pro | `livewire/flux-pro` in `composer.json` or `composer.lock` |

What it found is printed as the summary line at the top of the run, and it
decides which tasks you are offered.

## Preflight

Two conditions stop a run before anything is asked.

**`chisel.php` is still present.**

> This starter kit still has chisel.php — run `php artisan install:features`
> first, so refit sees the file tree you are actually keeping.

The kit ships every authentication feature at once and `install:features` carves
the unwanted ones away, deleting `chisel.php` when it is done. `laravel new` runs
that step for you, so a normally created project never has the file — if refit
finds one, the carving is still pending. Not overridable, and deliberately so:
refitting a tree that is about to be chiselled means rewriting views you are
about to delete. The longer version is in
[Supported starter kits](/docs/using-refit/reference/starter-kits#installfeatures-and-chiselphp).

**The working tree is not clean, or is not a repository at all.**

> Your git working tree has uncommitted changes. Commit or stash them first so
> `git checkout .` can undo this run, or pass `--force`.

Refit rewrites files in place and keeps no backup of its own, so git *is* the
undo. `--force` skips this check and both of its halves.

## Ask

Four questions, in order — and the order is the point, because each one narrows
the next:

1. **Library.** Keep Flux, or replace it. See
   [Libraries](/docs/using-refit/guide/libraries). A target the project is not set
   up for is still offered — installing it is the first thing the plan does.
2. **Icons.** Only the sets your chosen library can resolve are offered. See
   [Icons](/docs/using-refit/guide/icons).
3. **Layouts.** Which of the kit's two app shells and three auth layouts the
   application should render — one question per family, defaulting to the one it
   renders now. See [Layouts](/docs/using-refit/guide/layouts).
4. **Tasks.** A multiselect of the tasks that fit the detected kit *and* the
   chosen target. Only applicable tasks are listed, so you are never asked to
   pick something that would do nothing. See
   [Tasks](/docs/using-refit/guide/tasks).

The layout answers come before the task list for the same reason the library
comes before the icons: one of the cleanup tasks deletes the layouts nothing
renders, and "nothing renders it" has to mean the shell this run is leaving
rather than the one the kit shipped.

Keeping Flux adds one question between the first two: whether to
[add Flux Pro](/docs/using-refit/guide/libraries#flux-pro), asked only when the
project does not have it already. It comes before the rest because it changes
what the project *is* — one of the cleanup tasks is only worth offering to a
project staying on the free tier.

A task can then ask a follow-up question of its own, and only the tasks you
picked get to ask — which corner [the toasts stack in](/docs/using-refit/guide/tasks#move-the-toast-stack-to-another-corner),
what a guest gets [where the user menu was](/docs/using-refit/guide/tasks#what-the-log-in-and-register-buttons-show),
which accounts [the login page offers a way in as](/docs/using-refit/guide/tasks#offer-developer-logins-on-the-login-page).
Most take one answer. One whose options do not rule each other out takes several,
and comes as a multiselect rather than a select. The interface behind both is in
[writing your own task](/docs/using-refit/guide/custom-tasks#asking-a-follow-up-question).

Pick a handful of tasks and the follow-ups arrive one after another, so each
task's name — the line you ticked it by — goes above its own questions. A
question is then free to read as a follow-up to the task rather than saying the
whole of it again, and a run of them never leaves you wondering which task you
are answering for.

## Plan

Your answers become a list of actions, sorted into stages that run in order:

| Stage | What lands here |
|---|---|
| `Dependencies` | Installing what the plan is about to rewrite onto, before anything reads it |
| `Write` | Creating or overwriting files |
| `Move` | Moving, renaming and deleting files |
| `Reconcile` | Whole-tree reference rewriting, once every file has stopped moving |
| `Format` | Formatting and asset builds |
| `Finish` | Anything that must happen after the project is otherwise final |

The stages are what keep two tasks from tripping over one another: files stop
moving before the reconcile pass rewrites the references to them. When the plan
is not empty, refit appends two of its own: `./vendor/bin/pint --dirty` to the
`Format` stage, so the files it touched come out formatted, and
`php artisan view:clear` to `Finish`, so Blade stops serving views it compiled
from the tree you no longer have. The kit installs `livewire/blaze`, which folds
one component's source into another's compiled output — so a stale compiled view
is not even limited to the files refit rewrote.

A plan with nothing in it ends the run there:

> Nothing to do — the choices you made leave the project as it is.

## Confirm

The plan is printed in full, one line per action, grouped by stage. Answering no
leaves the project untouched; `--dry-run` prints the same list and exits before
the question.

## Apply

Actions run in stage order, each one echoed as it goes. Afterwards refit prints
any warnings, writes them to `REFIT-NOTES.md` if there are any
([configurable](/docs/using-refit/reference/configuration)), and offers to remove itself.

A failure is reported and stepped over — a half-applied run is harder to reason
about than one skipped file, and a clean tree means `git checkout .` is always
there. The `Dependencies` stage is the exception: it installs what every later
stage rewrites your views *onto*, so a failure there stops the run instead. It is
the first stage, so nothing has been touched yet and there is nothing to unpick.

## Running without prompts

`--answers` takes the same shape the prompts produce, which is also how the test
suite drives the command:

```bash
php artisan refit --answers='{"icons":"lucide","tasks":["partials-to-components","namespace-components"]}'
```

| Key | Value |
|---|---|
| `library` | `flux` or `sheaf`. Omitted means `flux`, which is what the kit ships. An unregistered key fails the run rather than falling back |
| `icons` | An icon set your chosen library offers. Anything else falls back to that library's first choice |
| `layouts` | An object keyed by layout family — `{"app":"header","auth":"split"}`. A family left out, or answered with a layout the kit does not have, keeps the one it renders now. See [Layouts](/docs/using-refit/guide/layouts) |
| `tasks` | A list of task keys. Unknown keys are ignored — see [Tasks](/docs/using-refit/guide/tasks) for the list |
| `flux-pro` | `true` to add [Flux Pro](/docs/using-refit/guide/libraries#flux-pro) using a licence Composer already holds, or an object with `email` and `key` for a machine where it does not. Omitted means no |
| A task's own key | An object of that task's follow-up answers, for a task that asks any. A missing or unoffered answer falls back to the question's default; a question that takes several answers reads a list and drops the values it never offered one at a time |

With `--answers` there is no confirmation step (passing answers *is* the
confirmation) and no offer to remove refit at the end. Combine it with
`--dry-run` to render a plan non-interactively.
