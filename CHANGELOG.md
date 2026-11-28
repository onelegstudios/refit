# Release Notes

## [Unreleased](https://github.com/onelegstudios/refit/compare/v0.1.0...1.x)

### Added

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
