# Internal icon reporting — the internals branch swallows one condition

Refit reports every icon it cannot translate, with one exception: the branch
that handles the icons Flux renders from inside its own components reports a
missing *mapping* but not missing *artwork*. The views branch reports both.

Written 2026-12-01, found while rewriting [docs/icons.md](../docs/icons.md).

**This is a consistency fix, not a bug fix.** Neither condition can reach a real
user while the unit tests pass — see "Why nothing is broken today" below. Do it
when touching `IconPlanner` anyway; it does not earn a commit of its own.

---

## What the code does now

`IconPlanner::contribute()` loops the internal names and skips on two
conditions at once ([src/Libraries/Flux/IconPlanner.php:186](../src/Libraries/Flux/IconPlanner.php:186)):

```php
$lucide = self::toLucide($name);

if ($lucide === null || ! $this->generator->has($lucide)) {
    continue;
}
```

The warning that explains the skip is built in `internals()`
([src/Libraries/Flux/IconPlanner.php:263](../src/Libraries/Flux/IconPlanner.php:263))
and filters on `self::toLucide($name) === null` alone. So:

| Condition | Views branch | Internals branch |
|---|---|---|
| No mapping | Reported per name, with the files it appears in | Reported once, as a list |
| Mapping but no bundled artwork | Reported ([:157](../src/Libraries/Flux/IconPlanner.php:157)) | **Silently skipped** |

A second asymmetry, deliberate and worth keeping: the untranslatable check sits
inside `if ($scanned !== [])`, so the fallback path through
`Internals::names()` never runs it. That path returns refit's own committed
list, where an untranslatable name is a refit defect rather than something the
user can act on, and it is already caught at build time.

## Why nothing is broken today

- [tests/Unit/IconsTest.php:11](../tests/Unit/IconsTest.php:11) asserts bundled
  artwork for every value of `IconMap::HEROICONS_TO_LUCIDE` and
  `OwnedIcons::ARTWORK`. `toLucide()` returns one of those or null, so a
  non-null return cannot fail `generator->has()`.
- [tests/Unit/IconsTest.php:33](../tests/Unit/IconsTest.php:33) and
  [:39](../tests/Unit/IconsTest.php:39) assert every name in
  `internal-icons.json` is translatable and has artwork.
- [bin/scan-flux-internals.php:354](../bin/scan-flux-internals.php:354) reports
  untranslatable recorded names when the manifest is regenerated.

The views-branch warning at `:157` is reachable only by injecting an
`OverrideGenerator` with a pruned icon directory, which is exactly what
[tests/Feature/IconPlannerTest.php:207](../tests/Feature/IconPlannerTest.php:207)
does via the `iconsWithout()` helper.

So the value of the fix is that the code stops leaning on an invariant proved
three files away. A future contributor who adds a mapping and forgets the
artwork gets a sentence instead of a missing override.

## 1. Split the condition

- [ ] In `internals()`, return the names *with* their resolved artwork, or move
      the skip decision into one place, so the reason for a skip is known where
      the warning is written. Two filters over the same list that must agree is
      what caused this.
- [ ] Report a mapped-but-unbundled internal name in the same voice as the
      no-mapping warning: Flux draws it itself, there is no file to name, so it
      is a list rather than a per-name line.

Suggested wording, parallel to the existing two:

> No Lucide artwork bundled for these, so Flux goes on drawing them as
> Heroicons: chevron-up-down, x-mark.

- [ ] Keep the fallback path free of both warnings, and say in a comment why:
      the recorded list is refit's own, guarded by `IconsTest`, and a warning
      there would tell the user about a defect only a contributor can fix.

## 2. Tests

- [ ] A feature test alongside
      [IconPlannerTest.php:207](../tests/Feature/IconPlannerTest.php:207), using
      the same `iconsWithout()` helper, asserting the new warning and that no
      override is planned for the name.
- [ ] It needs a project with real Flux stubs to take the scanned branch —
      the starter-kit fixtures are sources without a `vendor` directory, so
      they fall through to the recorded list. Either write a throwaway stub
      directory the way `projectWithView()` writes a view, or extend that
      helper. `tests/Pest.php:99` has the licensed-stubs-or-skip pattern, but a
      skip is the wrong answer for a test that should run everywhere.
- [ ] `it('reports nothing it could not translate for a stock kit')`
      ([:229](../tests/Feature/IconPlannerTest.php:229)) must stay green for
      every variation.

## 3. Documentation

- [ ] [docs/icons.md](../docs/icons.md) "Unsupported names" lists both failure
      modes for view icons. Decide whether the internals list is worth a line
      there or whether it belongs in "The icons Flux draws itself" — the
      reader's question is the same either way: why is one icon still a
      Heroicon?

## Verification

- [ ] `composer test`
