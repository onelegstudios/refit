---
title: The refit command
description: The five stages of a run, the options, and the checks that stop one.
order: 3
---

# The refit command

```bash
php artisan refit
```

The command runs in five stages: **detect, ask, plan, confirm, apply**. Nothing
touches disk until you have seen the plan and agreed to it.

| Option       | What it does                                                             |
| ------------ | ------------------------------------------------------------------------ |
| `--dry-run`  | Print the plan and exit without changing anything                        |
| `--force`    | Run even though the git working tree is dirty, or there is no repository |
| `--answers=` | JSON answers, for a run with no prompts                                  |

## Detect

Refit probes the filesystem rather than asking you what you installed. Every
signal is a file that either survived `install:features` or did not:

| Signal                   | Read from                                                           |
| ------------------------ | ------------------------------------------------------------------- |
| Component style          | `app/Livewire/Settings` — only the class-component variant ships it |
| Teams                    | `app/Models/Team.php`                                               |
| WorkOS AuthKit           | `laravel/workos` in `composer.json`                                 |
| Passkeys                 | `resources/js/passkeys.js`                                          |
| Two-factor, registration | The kit's auth views, under either component style                  |
| Flux Pro                 | `livewire/flux-pro` in `composer.json` or `composer.lock`           |

What it found is printed as the summary line at the top of the run, and it
decides which tasks you are offered.

## Preflight

Two conditions stop a run before anything is asked.

### `chisel.php` is still present

> This starter kit still has chisel.php — run `php artisan install:features`
> first, so refit sees the file tree you are actually keeping.

The kit ships every authentication feature at once, and `install:features` carves
the unwanted ones away. `laravel new` runs that step for you, so a normally
created project never has the file.

This check cannot be overridden. Refitting a tree that is about to be chiselled
means rewriting views you are about to delete. The longer version is in
[Supported starter kits](/docs/reference/starter-kits#installfeatures-and-chiselphp).

### The working tree is not clean

> Your git working tree has uncommitted changes. Commit or stash them first so
> `git checkout .` can undo this run, or pass `--force`.

Refit rewrites files in place and keeps no backup of its own, so git _is_ the
undo. `--force` skips this check, including the case where there is no repository
at all.

## Ask

Four questions, in order. The order matters, because each answer narrows the
next.

1. **Library.** Keep Flux, or replace it. See [Libraries](/docs/libraries). A
   target the project is not set up for is still offered — installing it is the
   first thing the plan does.
2. **Icons.** Only the sets your chosen library can resolve are offered. See
   [Icons](/docs/icons).
3. **Layouts.** Which of the kit's two app shells and three auth layouts to
   render, one question per family, defaulting to the one you render now. See
   [Layouts](/docs/layouts).
4. **Tasks.** A multiselect of the tasks that fit both the detected kit and the
   chosen library. See [Tasks](/docs/tasks).

The layouts come before the tasks because one of the cleanup tasks deletes the
layouts nothing renders, and "nothing renders it" has to mean the shell this run
is leaving behind.

Keeping Flux adds one question between the first two: whether to
[add Flux Pro](/docs/libraries#flux-pro), asked only when the project does not
have it already.

### Follow-up questions

A task can ask a question of its own, and only the tasks you picked get to ask:

- which corner [the toasts stack in](/docs/tasks#move-the-toast-stack-to-another-corner)
- what a guest gets [where the user menu was](/docs/tasks#what-the-log-in-and-register-buttons-show)
- which accounts [the login page offers a way in as](/docs/tasks#offer-developer-logins-on-the-login-page)

Most take one answer. A question whose options do not rule each other out comes
as a multiselect instead. The interface behind both is in
[Writing your own task](/docs/custom-tasks#asking-a-follow-up-question).

Each task's name is printed above its questions, so a run of follow-ups never
leaves you wondering which task you are answering.

## Plan

Your answers become a list of actions, sorted into stages that run in order:

| Stage          | What lands here                                                    |
| -------------- | ------------------------------------------------------------------ |
| `Dependencies` | Installing what the plan is about to rewrite onto                  |
| `Write`        | Creating or overwriting files                                      |
| `Move`         | Moving, renaming and deleting files                                |
| `Reconcile`    | Whole-tree reference rewriting, once every file has stopped moving |
| `Format`       | Formatting and asset builds                                        |
| `Finish`       | Anything that must happen after the project is otherwise final     |

The stages are what keep two tasks from tripping over one another: files stop
moving before the reconcile pass rewrites the references to them.

When the plan is not empty, refit appends two steps of its own:

- `./vendor/bin/pint --dirty` to `Format`, so the files it touched come out
  formatted.
- `php artisan view:clear` to `Finish`, so Blade stops serving views it compiled
  from the tree you no longer have. The kit installs `livewire/blaze`, which
  folds one component's source into another's compiled output, so a stale
  compiled view is not limited to the files refit rewrote.

A plan with nothing in it ends the run there:

> Nothing to do — the choices you made leave the project as it is.

## Confirm

The plan is printed in full, one line per action, grouped by stage. Answering no
leaves the project untouched. `--dry-run` prints the same list and exits before
the question.

## Apply

Actions run in stage order, each one echoed as it goes. Afterward refit prints
any warnings, writes them to `REFIT-NOTES.md` if there are any
([configurable](/docs/reference/configuration)), and offers to remove itself.

A failure is reported and stepped over. A half-applied run is harder to reason
about than one skipped file, and `git checkout .` is always there.

`Dependencies` is the exception: it installs what every later stage rewrites your
views _onto_, so a failure there stops the run. It is the first stage, so nothing
has been touched yet.

## Running without prompts

`--answers` takes the same shape the prompts produce, which is also how the test
suite drives the command:

```bash
php artisan refit --answers='{"icons":"lucide","tasks":["partials-to-components","namespace-components"]}'
```

| Key              | Value                                                                                                                                                                                                |
| ---------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `library`        | `flux` or `sheaf`. Omitted means `flux`. An unregistered key fails the run rather than falling back                                                                                                  |
| `icons`          | An icon set your chosen library offers. Anything else falls back to that library's first choice                                                                                                      |
| `layouts`        | An object keyed by layout family — `{"app":"header","auth":"split"}`. A family left out, or answered with a layout the kit does not have, keeps the one it renders now. See [Layouts](/docs/layouts) |
| `tasks`          | A list of task keys. Unknown keys are ignored — see [Tasks](/docs/tasks) for the list                                                                                                                |
| `flux-pro`       | `true` to add [Flux Pro](/docs/libraries#flux-pro) using a licence Composer already holds, or an object with `email` and `key` for a machine where it does not. Omitted means no                     |
| A task's own key | An object of that task's follow-up answers. A missing or unoffered answer falls back to the question's default                                                                                       |

With `--answers` there is no confirmation step — passing answers _is_ the
confirmation — and no offer to remove refit at the end. Combine it with
`--dry-run` to render a plan non-interactively.
