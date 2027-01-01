# Maintaining the DevOps files of all modules

This page is for the people who look after the organization. Module developers find everything in the [README](../README.md).

Maintain one set of development tools for the XoopsModules organization. Run the installer from this repository. It selects a profile from the target branch and generates the module files. An ordinary checkout of module-devops also contains central administration code that must stay here.

See the [reference](REFERENCE.md) and the [pilot results](pilot-results.md). The v1 workflow interface supports 25x, 27x, 28x and 40x. A release of this repository does not rename module branches.

## Local installation

Use PHP 8.2 or newer, Composer 2 and Git. Use PHP 8.4 for consistent local QA. The generator itself needs only PHP and Git. Use an isolated checkout when reviewing an upgrade.

~~~sh
php bin/devops.php --module=../extcal --branch=25x --dry-run
php bin/devops.php --module=../extcal --branch=25x --apply
php bin/devops.php --module=../extcal --branch=25x --verify
~~~

The default mode is preview. Omit --branch to read the current Git branch. Use --repo=extcal if the checkout directory has a different name. A branch argument selects configuration only. It never checks out a different branch.

| Branch | Profile | XOOPS target | PHP checks |
|---|---|---|---|
| master, main | auto | From min_xoops | Starts at the higher of the profile and min_php |
| 25x | 25x | 2.5.11 | 7.4, 8.0 through 8.6 |
| 27x | 27x | 2.7.x | 8.2 through 8.6 |
| 28x | 28x | 2.8.x | 8.4 through 8.6 |
| 40x | 40x | 4.0.x | 8.4 through 8.6 |

On main and master, 2.5.x maps to 25x, 2.7.x to 27x, 2.8.x to 28x and 4.0.x to 40x. Missing or unsupported XOOPS versions require an explicit selection. A higher declared PHP minimum raises the generated Composer requirement, syntax matrix, Rector and PHPStan targets on every branch. For example, 2.7.4 and PHP 8.4 select 27x with PHP 8.4 through 8.6.

The installer respects existing PSR-4 mappings and otherwise looks for a declared namespace in src/ and class/. Unit runs can supply module-specific doubles in tests/unit-bootstrap.php. A configured XOOPS integration boot skips that file.

Edit config/branches.json for shared defaults and config/overrides.json for exceptions such as {"example:main":"27x"}. Use --profile=27x for an explicit local decision. Record lasting exceptions in the overrides file. Version warnings are advisory during install and fail verification. Review any difference before merging, particularly main or master repositories that have already moved to a newer core.

Each output line is JSON. Status 0 means a successful operation, 1 means verification found pending changes or warnings, and 2 indicates a conflict or failure. On a conflict the module is left unchanged. An apply run backs up changed existing files in a private temporary directory. Keep your normal Git history and review the diff before committing.

## What is managed

- profiles holds each PHP matrix and minimum versions. The shared root tool configurations are used both here and by the generator. common contains consumer-only templates.
- .xoops-devops.json records module identity, selected branch, profile, workflowRef, sonar opt-in, and hashes of managed content. Commit it with the generated files.
- Existing Composer keys belong to the module. Only absent keys or previously managed unmodified values are updated. Check the reported collisions and refresh a tracked lockfile if dependencies changed.
- Existing ignore and attribute rules are preserved outside marked blocks. A customized managed file stops installation. Review its diff against the proposed template before resolving the conflict.
- Existing PHPStan baselines, module tests, licenses, changelogs, READMEs and application files stay in place. Retired or disabled files are never deleted automatically. Review obsolete callers when turning a feature off.
- The generator never runs module code, invokes Composer in the target, changes permissions or updates databases. Static version and language checks recognize literal declarations. Dynamic declarations need review.

## Repository inventory and updates

~~~sh
php bin/devops.php --org=XoopsModules --pilots --dry-run
php bin/devops.php --org=XoopsModules --repo=extcal --branch=27x --verify
php bin/devops.php --org=XoopsModules --all --dry-run > inventory.jsonl
~~~

The pilots are listed in config/pilots.json. Fleet runs create fresh shallow clones under the printed temporary directory. They leave those copies for review, so plan disk space and clean up finished runs. The all-repository inventory uses the authenticated GitHub CLI and skips forks, archived and disabled repositories, configured exclusions, unsupported branches and trees without xoops_version.php. A manual review workflow provides a read-only Actions summary.

### The first pull request for a module

The `--pr` mode never runs code of a module, so its PHPStan lists are empty, and older findings turn the checks red. For the first pull request, clone the module, run `xoops-module.cmd` with "Set up", and open the pull request from there. Then the list is filled, and the result is known. Use `--pr` for later updates.

### First PHPStan baseline

Run composer install in a trusted pilot checkout. Inspect composer analyse and composer analyse:tests before running composer analyse:baseline once. This initializes phpstan-baseline.neon and phpstan-tests-baseline.neon only if both still match the empty installer templates. Review and track the two files with the module. Run both analysis commands again. PHPStan compares messages, file paths and counts. New findings fail CI. Existing baselines are never refreshed by synchronization or CI. When maintaining a baseline, review removals and keep new defects out of it.

The shared CI reports formatting and Rector proposals as warnings. Other tool failures block CI. Local composer qa remains strict about suggestions.

### Publishing

The release job reads both numeric minimums from the tagged xoops_version.php without executing it. It includes a marker such as `<!-- min_xoops: 4.0.0, min_php: 8.4 -->` alongside generated notes. An unresolved or ambiguous minimum blocks publication. The module check also rejects profile mismatches. Hyphenated version tags produce GitHub prereleases.

1. Review and publish the shared workflows in XoopsModules/module-devops. Establish the reviewed v1 tag or pin a 40-character commit in workflowRef. Keep incompatible workflow changes on a new major version.
2. Preview the pilots, review metadata warnings and resolve any managed file conflicts. Check with a dedicated test site before installing on a production site.
3. Only when authorized, run the following commands with an account permitted to push workflow changes and create pull requests. Configure Git authentication and gh separately.

~~~sh
php bin/devops.php --org=XoopsModules --repo=extgallery --branch=25x --pr
php bin/devops.php --org=XoopsModules --pilots --pr
php bin/devops.php --org=XoopsModules --all --pr
~~~

The all-repository PR mode targets enrolled branches with a manifest. A named repository or pilot list supports initial enrollment. Set managed to false to opt out. The CLI checks the central workflow reference before pushing. It creates a separate branch for each target and baseline release, skips existing open PRs for that branch, and never force-pushes or auto-merges. Review existing PRs before issuing a new release. Check the returned exit code and stderr for errors.

## Running checks in a module

~~~sh
composer install
composer validate --strict
composer qa
composer audit
~~~

- composer lint parses PHP sources with the running interpreter. PHP 7.4 users can run php .xoops-ci/check.php lint without installing modern dev dependencies. Development configurations using newer syntax are excluded from runtime lint.
- composer check:module checks the module version, PHP minimum and expected XMF migration filename. It flags mismatches for review. It does not execute SQL or prove a migration safe.
- composer cs:check, composer analyse, composer analyse:tests, composer rector and composer test:unit run the individual gates. Review diagnostics before running cs:fix, rector:fix or analyse:baseline. PHPUnit code uses a separate PHPStan configuration targeting at least PHP 8.2. The 25x profile omits the modern XOOPS Rector set because legacy database APIs differ.
- composer test:integration requires XOOPS_ROOT_PATH pointing to a configured disposable htdocs with this checkout installed at modules/<dirname>. Set XOOPS_TEST_HOST when needed. It checks the active module and queries the declared tables. A failed boot fails the command. Run composer test:integration:suite for real PHPUnit Integration tests, which must be present. composer test:coverage requires a coverage driver.
- PHPStan reads English constant names without including language files. It knows XOOPS from `stubs/xoops.stub`, which is generated from the real core of that version.
- The reusable CI separates runtime checks from modern tooling. Runtime jobs run the standalone calendar, GD and upgrade scripts when present. Configured-site integration remains a separate local check.
- The reusable release workflow checks the module directory, validates archive contents and attaches the ZIP on version tags. Modules with runtime Composer dependencies need their own dependency packaging step.
- SonarCloud scans the modules with its Automatic Analysis. It needs no token and no workflow. To limit the scan, add a .sonarcloud.properties file with plain folder names to the default branch.
- Only a module that wants test coverage in SonarCloud needs the optional CI scan. First turn off Automatic Analysis for that project (Administration > Analysis Method), because SonarCloud refuses to run both. Then set sonar to true in the manifest, apply again, check the generated project key and organization, and configure SONAR_TOKEN.

## Organization defaults

The organization/ directory is the source of [XoopsModules/.github](https://github.com/XoopsModules/.github). GitHub shows these pages for every module without pages of its own. Change them here first, then there. Repository-specific issue and security links should remain local. Existing repository community documents take precedence. The central tar workflow and its script are excluded from consumer installations.

## Maintaining this repository

### After a new XOOPS version

The files in `stubs` tell PHPStan which classes, functions and constants XOOPS has. Generate the file again from the full download, then raise RELEASE in bin/devops.php:

~~~sh
composer install
php bin/build-stubs.php 27x path/to/htdocs
~~~

Without a current file, new functions of the core are reported as mistakes.

### Checks

Run composer install and composer qa here. The tests include a six-branch fixture exercise for profile selection, Composer merge, preserved files, repeatability and conflict handling. Change the baseline release constant in bin/devops.php when publishing a new installer version. Keep the versioned workflow interface backward compatible.

### The tar.gz of every release

Administrators can download each module as a ZIP or as a `tar.gz`, with the same files in both.
You upload or build only the ZIP. `release-tar-gz.yml` runs once an hour in this repository,
finds the releases that have a ZIP but no `tar.gz`, makes the `tar.gz` from the ZIP, compares both
and adds it to the release. If the ZIP has a `.sha256` file, the `tar.gz` gets one too. The modules
need no file and no setting for it.

- To run it at once: *Actions → Release tar.gz → Run workflow*. "Try only" is ticked at first;
  clear it to upload.
- It never replaces a file. After replacing a ZIP, delete the `tar.gz` of that release, and the
  next run makes a new one.
- It covers all releases since 2026-12-28 and, of the older ones, the latest release of a module.
  Private and archived repositories are left out; GitHub does not allow changes to archived ones.
- It uses the secret `XOOPS_MODULES_TARGZ`. When that token expires, the runs fail until a new one
  is saved.
- GitHub pauses scheduled workflows in a repository without any activity for 60 days. If that
  happens, enable the workflow again on the *Actions* page.
