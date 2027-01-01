# Reference: every command and file

You do not need this page to use the checks. The [first ten minutes](TUTORIAL.md) show the easy way: `xoops-module.cmd`, `composer check` and `composer fix`. This page explains the single steps behind them. The example is XMF Blog on `40x`.

**Start with a local preview.** You can run the installer and the module checks without GitHub write access or a running XOOPS site. Only the integration section needs a configured site.

## What the repository does

`module-devops` maintains shared settings for testing, static analysis and packaging across XOOPS modules. Its installer reads your branch and `xoops_version.php`, selects a compatibility profile, then prepares files in your module repository. Small GitHub Actions workflows in the module call the shared workflows here.

Keep the two repositories separate. Run the installer from `module-devops` and run Composer checks from the **module**. Copying the entire tools repository into a module would also copy its administration scripts and its own release configuration.

The installer leaves application code and database tables alone. Installing the development tools does not install or upgrade your module in XOOPS.

## 1. Prepare your checkout

Use Git, PHP CLI 8.2 or later for the installer, and Composer 2 for the development tools. PHP 8.4 is a good starting point for the examples. Use a newer interpreter if your module requires it.

The commands below use PowerShell. On Linux or macOS, the PHP, Git and Composer commands work the same way once you substitute your paths and shell variables.

~~~powershell
$devops = 'C:/work/module-devops'
$module = 'C:/work/xmfblog'
$repo = 'xmfblog'
$target = '40x'

Set-Location $devops
php -v
composer --version
git -C $module status --short --branch
~~~

Use a clean checkout of the target branch or a separate working copy. If you are preparing a pull request on a feature branch, set `$target` to the branch that will receive it. **`--branch` selects settings and CI triggers. It never switches Git branches.** Without this option the installer reads the current branch.

`--repo` is the GitHub repository name. For a checkout named `volunteers-28x`, use `--repo=volunteers --branch=28x`. The installed XOOPS directory name comes from the module's `dirname` when available.

## 2. Check the compatibility profile

Review these fields in `xoops_version.php`. Keep the minimums as literal strings so the installer and release job can read them without executing the module.

~~~php
$modversion['dirname']   = 'xmfblog';
$modversion['min_xoops'] = '4.0.0';
$modversion['min_php']   = '8.4';
~~~

| Target branch | XOOPS line | Default PHP syntax checks |
|---|---|---|
| `25x` | 2.5.11.x | 7.4 and 8.0 through 8.6 |
| `27x` | 2.7.x | 8.2 through 8.6 |
| `28x` | 2.8.x | 8.4 through 8.6 |
| `40x` | 4.0.x | 8.4 through 8.6 |
| `main` or `master` | Selected from `min_xoops` | Uses the selected profile |

The installer requests XMF `^1.6` for `27x`, `^1.8@beta` for `28x` and `^2.0@alpha` for `40x`. It adds ModuleTools and Helpers only when the module uses them. For a previously enrolled 28x checkout, review the dependency change and refresh the local lock with `composer update xoops/xmf --with-dependencies` if needed.

PHPStan runs at level 5 without the strict rules for `25x` and `27x`, and at level 8 with them for `28x` and `40x`.

Modules for `28x` and `40x` also get [type-coverage](https://github.com/TomasVotruba/type-coverage). The easy set-up looks if every parameter, return value, property and constant has a type in the code. It looks at the module, not at its tests. If so, it writes `"allTypes": true` into `.xoops-devops.json`, and from then on the check reports a missing one. Other modules do not get this rule until their types are complete: add them, then choose "Set up" again.

A higher `min_php` raises the starting version. For example, wgArticle on `main` declares XOOPS 2.7.4 and PHP 8.4. It receives the `27x` profile and checks PHP 8.4, 8.5 and 8.6.

If automatic selection fails, check the literal minimums first. For a deliberate exception, add an explicit option such as `--profile=27x` to the installer commands. A shared exception belongs in [config/overrides.json](../config/overrides.json). A profile cannot make incompatible application code run on an older core.

## 3. Preview, apply and verify

From the tools repository, run the preview.

~~~powershell
php bin/devops.php --module="$module" --repo=$repo --branch=$target --dry-run
~~~

Preview is the default. Read the JSON line before applying anything. On a first installation, expect `status` to be `pending` and `files` to list the proposed changes. Check the profile in `id`, then read `warnings` and `conflicts`.

| Status | What to do |
|---|---|
| `pending` | Review the proposed files and confirm the intended branch. |
| `conflict` | Save your local edits and compare the named files with the shared templates. Resolve ownership before retrying. |
| `applied` | Inspect the changes and run verification. |
| `current` | No file changes are pending. Check for warnings too. |

Once the preview looks right, apply the files and check that a second run would leave them unchanged.

~~~powershell
php bin/devops.php --module="$module" --repo=$repo --branch=$target --apply
git -C $module status --short
git -C $module diff
php bin/devops.php --module="$module" --repo=$repo --branch=$target --verify
$LASTEXITCODE
~~~

A successful verification of the example produces this result.

~~~json
{"repo":"xmfblog","branch":"40x","id":"40x","status":"current","warnings":[],"conflicts":[],"files":[]}
~~~

Exit code `0` means the command succeeded. A preview can succeed with pending changes. Verification returns `1` for pending changes or warnings. A conflict or command failure returns `2`. Read stderr for details. Verification checks synchronization. Run the tests separately.

### What to review in Git

`git diff` omits new untracked files. Check `git status --short` as well.

| File or directory | Developer responsibility |
|---|---|
| `.xoops-devops.json` | Commit this manifest with the generated files. It records the branch, profile, workflow reference and managed hashes. Leave the hashes intact. |
| `composer.json` | Review dependencies, scripts and PSR-4 mappings. The installer preserves existing custom settings. Check any reported collisions. |
| `.github/workflows/` | Confirm the target branch, PHP matrix and shared workflow reference. |
| `.xoops-ci/`, `stubs/`, `*.dist`, `rector.php` | Review generated checks and configuration. Prefer supported local overrides for personal settings. |
| `tests/` | Keep existing tests and add tests for module behavior. The generated metadata test checks layout and minimum PHP only. |
| `.scrutinizer.yml` | For Scrutinizer, if you use it: the XOOPS and PHP of the branch. Other modules that your old file reads stay. The set-up replaces a file that reads an old XOOPS, or that has no `build:` and so was made for the first engine of Scrutinizer. It says so before it asks. Any other file of your own is left alone. |
| `.gitignore`, `.gitattributes` | Keep your own rules outside the marked blocks. When there are only old standard lines around a block, the set-up takes them out. The attributes control what ships in release archives. |

The installer backs up changed existing files under a temporary directory and prints its path. Keep that path until you have reviewed the result. To undo an installation, restore only the affected tracked files from your clean starting point or backup and remove only the newly created files you reviewed.

## 4. Run checks in the module

Switch to the trusted module checkout. Review Composer scripts and allowed plugins before installing dependencies.

~~~powershell
Set-Location $module
composer install
composer validate --strict
composer test:unit
composer analyse
composer analyse:tests
~~~

If the module tracks a lockfile and its dependencies changed, resolve the reported dependency changes and review the lockfile diff. Keep `vendor/` and generated caches out of your commit.

| Command | What it checks |
|---|---|
| `composer lint` | PHP syntax using the current interpreter |
| `composer check:module` | Module version, declared XOOPS and PHP minimums against the generated profile, and applicable XMF migration filenames |
| `composer test:unit` | PHPUnit unit tests, including the generated metadata test |
| `composer analyse` | PHPStan analysis of module code |
| `composer analyse:tests` | PHPStan analysis of PHPUnit suites with a suitable PHP version |
| `composer cs:check` | Proposed formatting changes |
| `composer rector` | Proposed code transformations |
| `composer check` | All checks as on GitHub, with a summary in plain words. The complete texts are in `.build/check` |
| `composer fix` | Formatting, the same as `composer cs:fix` |
| `composer qa` | The strict local sequence, which stops at the first failed step |
| `composer audit` | Known dependency advisories, checked separately |

Run individual commands when you want to see all findings. Both `composer cs:fix` and `composer rector:fix` **rewrite files**. Review their previews first and test the resulting changes separately.

For a legacy branch, use an actual PHP 7.4 interpreter to check syntax without loading modern Composer tools. Substitute the installed executable path.

~~~powershell
& 'C:/path/to/php7.4/php.exe' .xoops-ci/check.php lint
~~~

A syntax pass does not exercise a module page, permissions or an upgrade. Test those on each supported XOOPS line. If a migration filename check fails, inspect the schema and upgrade path before renaming anything.

## 5. Establish a PHPStan baseline once

A baseline records reviewed findings that already exist. PHPStan can then fail on new findings while you work through older ones.

1. Inspect both analysis reports. Correct inaccurate autoload mappings, missing dependency declarations and missing core symbols first.
2. If both baseline files still contain the empty installer templates and the remaining findings are understood, run the following commands in the module.

~~~powershell
composer analyse:baseline
composer analyse
composer analyse:tests
~~~

3. Review and commit `phpstan-baseline.neon` and `phpstan-tests-baseline.neon`. A clean new module can keep the empty templates.
4. Fix new errors in the code. Remove obsolete entries as you resolve old findings.

The initialization command refuses to replace an established baseline. Synchronization preserves both files. PHPStan matches messages, paths and counts, so an identical new error in the same file can replace an old one without increasing the count.

## 6. Test with XOOPS

For unit tests, check the exact namespace and source directory in `composer.json`. XMF Blog uses this mapping even though it also has a `class/` directory.

~~~json
{"autoload":{"psr-4":{"XmfBlog\\":"src/"}}}
~~~

Use `composer dump-autoload` after correcting a mapping. Put module-specific test doubles in `tests/unit-bootstrap.php` if needed. The bootstrap skips those doubles when you request a real XOOPS runtime.

For an integration check, use a disposable site with the module installed and active. **The checkout running the command must be the same directory the site loads.** A separate copy with identical contents will fail this check. Open a fresh PowerShell session for the example and adjust the paths and host.

~~~powershell
$env:XOOPS_ROOT_PATH = 'C:/wamp64/www/400test0/htdocs'
$env:XOOPS_TEST_HOST = '400test0.lo'
Set-Location "$env:XOOPS_ROOT_PATH/modules/xmfblog"
try {
    composer test:integration
} finally {
    Remove-Item Env:XOOPS_ROOT_PATH, Env:XOOPS_TEST_HOST
}
~~~

The smoke test boots the site, checks that the module is active and reads each declared table. If you have PHPUnit integration tests in `tests/Integration/`, run `composer test:integration:suite` inside the same `try` block. That command fails on an empty or skipped suite.

## 7. Prepare a pull request and release

Before committing, review new files and existing diffs, including both baselines and the manifest. Include any module-owned test fixtures that the suite needs. Describe remaining warnings and the XOOPS and PHP versions you exercised.

The generated CI workflow runs on pushes and pull requests targeting the configured branch. Confirm the referenced shared workflows exist in [XoopsModules/module-devops](https://github.com/XoopsModules/module-devops) at the configured `workflowRef` before enabling remote runs. The default is `v1`. Local checks work independently of that publication.

Shared CI treats formatting and Rector proposals as warnings. Tool execution failures, failing tests and new PHPStan findings still fail CI. Local `composer qa` remains strict about proposed changes.

Before tagging a release, run these checks from the module checkout.

~~~powershell
php .xoops-ci/check.php module
php .xoops-ci/check.php release
~~~

The second command previews the compatibility marker. For XMF Blog it prints `<!-- min_xoops: 4.0.0, min_php: 8.4 -->`. XOOPS uses this information to filter releases by compatibility. Missing or ambiguous literal minimums block publication.

Use a hyphen for prereleases such as `v1.2.3-Alpha1`, `v1.2.3-Beta1` or `v1.2.3-RC1`. The workflow marks any matching tag containing a hyphen as a GitHub prerelease.

Pushing a matching version tag such as `v1.2.3` triggers publication. Check the tagged commit and its minimums carefully, especially when several branches share a repository. The workflow builds a ZIP from tracked files using `git archive`, checks the module folder and adds the marker to the GitHub release notes.

## 8. Keep the module current

After updating your local copy of `module-devops`, repeat the preview, apply and verify steps for each supported branch. Use the same target branch and review the diff each time. The installer leaves obsolete files in place for you to review.

To see what the published module branches would receive, return to the tools repository and run a read-only preview.

~~~powershell
Set-Location $devops
php bin/devops.php --org=XoopsModules --repo=extcal --branch=27x --dry-run
~~~

This uses a fresh clone and cannot see your uncommitted work. Use `--module` for local changes. Organization maintainers can find inventory and pull-request instructions in the [maintaining page](MAINTAINING.md#repository-inventory-and-updates).
