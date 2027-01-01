# Changelog

All notable changes to this module are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this module adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [1.5.0] - 2027-01-01

- Modules for `28x` and `40x`: when every parameter, return value, property and constant has a type, the check keeps it that
  way. The set-up finds out by itself. Modules with missing types, and all modules for `25x` and `27x`, work as before.
- The set-up says so when PHP is too old for the tools: PHPUnit 13 needs PHP 8.4.1, PHP 8.4.0 is not enough.

## [1.4.1] - 2027-01-01

- Dependabot really leaves PHPUnit alone now. The rule of 1.4.0 had no effect in modules without a `composer.lock`.

## [1.4.0] - 2026-12-31

- Modules for PHP 8.4 and newer (`28x`, `40x`, and others that need it) use PHPUnit 13. The others stay on PHPUnit 11,
  which runs on PHP 8.2, too.
- Dependabot no longer proposes a new major version of PHPUnit in the modules. It comes from here.
- The same standard files in every module: `.gitignore` always contains the private folders `00/`, `01/` and `02/`, and a
  missing `LICENSE` is added. Old standard lines from other templates go away when nothing else is around our block. With
  rules of your own in the file, it stays as it is.
- `.scrutinizer.yml` fits the branch: it reads XOOPS 2.5, 2.7 or 2.8 from `XOOPS/xoops`, or our stubs for 4.0, with the PHP
  version of the module. It replaces files that read `XoopsCore25` or were made for the first engine of Scrutinizer.
- The set-up removes `.codeclimate.yml`, its badge in the README and a `phpstan.neon` that only points out of the module.
  It names everything that goes before it asks, and it warns when Git contains files of a private folder.
- `composer test:coverage` always uses our settings, too, and PHPStan reports a missing file in folders such as `classes`.
- When Composer cannot get the tools, the set-up names the command that shows the reason.
- Formatting: aligned `=` and `=>` stay as they are, and so do `!$x` and `! $x`. The short `fn()` has no space, as in PER.

## [1.3.0] - 2026-12-31

- The easy way: drag a module onto `xoops-module.cmd` (or run `php bin/xoops-module.php`) to set up, check or fix it.
- Modules get `composer check`, with a summary in plain words, and `composer fix`.
- PHPStan knows all of XOOPS now: `stubs/25x.stub`, `27x.stub`, `28x.stub` and `40x.stub` are generated from the real
  core by `bin/build-stubs.php`. A module that had 914 findings before, most of them false alarms, now has 143.
- 27x modules get XMF from Composer, too. ModuleTools and Helpers are added when a module uses them.
- Milder PHPStan rules for `25x` and `27x`: level 5, no strict rules. `28x` and `40x` stay at level 8 with strict rules.
- The checks always use our settings. An old `phpstan.neon` or `phpunit.xml` in the module no longer gets in the way.
- On `master` or `main`, the set-up finds out by itself when the organization has a branch such as `25x` for this version.
- The message about a missing migration file says what is wrong and which file an update looks for.
- When the set-up stops halfway, the next one starts again cleanly: files, tools and lists of older findings.
- New README and tutorial for module developers. The details moved to `docs/REFERENCE.md` and `docs/MAINTAINING.md`.

- Removed dependabot-auto-merge.yml. GitHub blocks its trigger on public repositories by default, and it
  did not wait for the checks. Dependabot updates are reviewed and merged by hand.
- Added the first run on GitHub to the pilot results.
- Use the Automatic Analysis of SonarCloud instead of the CI scan for this repository. The CI scan stays
  available for modules that want test coverage.

## [1.2.0] - 2026-12-30

- Use XMF 1.8 on 28x and XMF 2.0 on 40x. Check module minimums against the generated profile in CI.
- Mark hyphenated release tags as prereleases and document the 28x and 40x pilot results.

- Resolve main and master from module requirements and include compatibility metadata in releases.
- Detect source namespaces, support WampServer CLI startup and include top-level PHPUnit tests.
- Expand XOOPS symbols and add guarded initial PHPStan baselines for runtime and test code.
- Report formatting and Rector proposals separately from tool failures in shared CI.

- Added the 28x profile for XOOPS 2.8.x with PHP 8.4 through 8.6.
- Added branch-aware profiles, a preview-first PHP installer, organization inventory and opt-in pull requests.
- Added reusable module CI, release and optional Sonar workflows, plus a separate organization defaults pack.
- Added consumer checks for PHP syntax, XMF schema filenames and configured XOOPS installations.
- Preserve custom Composer keys, ignore rules, baselines and tests. Block conflicting managed file updates.
- Avoid executing module language files during analysis. Correct XOOPS handler inheritance and database write stubs.

### Added

- `release-tar-gz.yml`: one hourly job in this repository adds a `tar.gz` to the module releases
  of the whole organization that have only a ZIP. Not to be copied into modules.
- `stubs/xoops.stub`: the XOOPS 2.7.3 error-screen ownership API —
  `xoops_recordErrorScreenOwner()`, `xoops_getRecordedErrorScreenOwner()` and
  `xoops_releaseErrorScreenOwner()`. Every error-screen provider calls these from its
  install/update/uninstall hooks, and they were being hand-copied into each module's local
  stub. Declared with the caveat attached: a `core27` profile describes the newest 2.7 API,
  so a module whose `min_xoops` is below 2.7.3 must keep its `function_exists()` guards.
- `docs/hosting-a-library-that-grabs-global-handlers.md`: how to stop a Composer package
  taking PHP's error handler, the session or the output buffer out from under XOOPS —
  refuse the side effect at the library's injection seam rather than undoing it afterwards,
  which breaks the library's own register/unregister pairing.
- README: an *Extending the stub* section, because declaring a class in the shared stub
  converts one `class.notFound` into a `method.notFound` per undeclared method and quietly
  invalidates matching baseline entries in every consuming module.
