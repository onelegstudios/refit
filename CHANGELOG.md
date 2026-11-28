# Release Notes

## [Unreleased](https://github.com/onelegstudios/refit/compare/v0.1.0...1.x)

### Added

- A new `profile-image` task gives the user somewhere to put a photograph. It
  writes a migration adding a nullable `avatar` column to `users`, an
  `avatarUrl()` on the user model beside the `initials()` the kit already has, a
  Livewire uploader rendered above the form on the profile settings page, and
  `php artisan storage:link` where nothing has linked the `public` disk yet.
  Choosing a file is the submit — Livewire has already uploaded it by then — and
  both replacing and removing delete the file they replaced. The uploader lands
  where the detected kit keeps a component, one file or two, and answers to
  `<livewire:settings.profile-image />` either way. The one question it asks is
  what the user menu does: the image by default, with the initials left in place
  as the fallback for anyone without one, or the initials kept and the image
  shown on the settings page only. The swap is driven by the
  `:initials="auth()->user()->initials()"` attribute rather than by a path, so it
  finds every avatar in the chrome and leaves a team's or another member's alone.
  Nothing is offered on the WorkOS variations, whose `avatar` column belongs to
  AuthKit, or to any project that declares an `avatar` of its own.
- A new `dark-mode-switch` task installs a dark mode switch as an anonymous Blade
  component and renders it above the user menu in every app layout. Nothing is
  asked: the sidebar shell gets the segmented control across the column
  (`variant="segmented" class="w-full"`) and the header shell the button that
  steps through the three appearances (`variant="cycle"`), decided by which
  container the menu is written inside. All five shapes — a cycling button (the
  default), a segmented control, a dropdown, a switch and an icon button — are
  written into the component behind a `variant` prop, so another placement asks
  for one by name and swapping a shell's shape is a word in that layout. The one
  question it asks is what to do about the appearance settings page: kept by
  default, or removed along with its route and its row in the settings menu —
  in which case the kit's own tests are pointed at `security.edit`, another
  route behind the same middleware, and any application code still naming the
  removed route is reported rather than rewritten. Every shape is built out
  of the target library's own components — `flux:switch` / `x-ui.switch`, its
  button in the quiet variant, its segmented radio group — and bound to Flux's
  `$flux` or Sheaf's `$theme` depending on where the run is heading.
- The run now asks which of the kit's layouts to render — two app shells and
  three auth layouts — and points `layouts/app.blade.php` and
  `layouts/auth.blade.php` at the answer. Asked after the icon set and before the
  task list, defaulting to the layout the kit renders, and answerable without
  prompts under `layouts` in `--answers`.

### Changed

- `single-layout` keeps the layout the run is going to render rather than the one
  the kit shipped, so choosing a new shell and the cleanup together deletes the
  layouts you turned down.


## [v0.1.0](https://github.com/onelegstudios/refit/compare/...v0.1.0) - 202x-xx-xx

Initial pre-release.
