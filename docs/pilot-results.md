# Module DevOps pilot | 2026-12-30

The first round used five upstream branches in fresh clones. A second round applied the installer to four local module copies and tested a separate Tool Shed checkout. No database schema was changed. After both rounds, v1.2.0 was published and Tool Shed ran the shared workflow on GitHub (see below).

## Local 28x and 40x pilots

All four copies passed strict Composer validation, the module check, PHP syntax checks on 8.4.29, 8.5.14 and 8.6.1, and repeat verification with WampServer PHP 8.4.29. PHPUnit ran on PHP 8.4. Both PHPStan passes reported zero new findings in each copy.

| Module | Branch | Installed XMF | PHPUnit passed | Assertions | Runtime baseline | Test baseline |
|---|---|---|---:|---:|---:|---:|
| Tool Shed | 40x | 2.0.0-alpha4 | 5 | 11 | 9 | 0 |
| XMF Blog | 40x | 2.0.0-alpha4 | 14 | 27 | 629 | 15 |
| Volunteers | 28x | 1.8.0-beta2 | 1 | 5 | 0 | 0 |
| Volunteers | 40x | 2.0.0-alpha4 | 1 | 5 | 2 | 0 |

The last two columns count existing findings recorded in PHPStan baselines. They remain open for review. The Volunteers tests check module metadata only. XMF Blog uses module-owned test doubles for user and module lookups.

The 28x installer requests XMF ^1.8@beta and 40x requests ^2.0@alpha. Regression tests confirm that the generated module check rejects incorrect XOOPS and PHP minimums. The release marker contained XOOPS 2.8.0 or 4.0.0 and PHP 8.4 as appropriate. Hyphenated tags such as v1.0.0-Beta1 select the prerelease flag. The first run on GitHub is described below. No module release has been published with the shared release workflow yet.

### Tool Shed transfer

The separate checkout retained its original license. Its 52 transferred files matched the pilot byte for byte. A fresh Composer installation passed the same five tests and both PHPStan checks. These repeat runs are excluded from the table totals. PHP-CS-Fixer proposed edits in 12 files and Rector in six. Shared CI treats these proposals as warnings. The local archive test verified the toolshed/ directory, license, manifest and runtime assets, and checked that development files were excluded.

## First run on GitHub

The tags v1.2.0 and v1 were published on 2026-12-31. Tool Shed (branch 40x) then passed the shared CI workflow on GitHub: PHP 8.4, 8.5 and 8.6 and the quality job. The modules use the tag v1, so a reviewed fix in this repository reaches all of them. Pin a commit in workflowRef only when a module needs a fixed build.

## First round of upstream results

| Repository | Branch | Commit | PHP parses | XMF name | PHPStan findings | Fixer files | Rector files |
|---|---|---|---:|---|---:|---:|---:|
| extcal | 25x | 2f3bb59f480b | 8/8 | Review | 3,911 | 130 | 96 |
| extcal | 27x | 8174966c5197 | 5/5 | OK | 2,483 | 129 | 67 |
| extgallery | 25x | af67ff439755 | 8/8 | OK | 4,696 | 121 | 94 |
| extgallery | 27x | 505f35ffcb2a | 5/5 | OK | 1,590 | 117 | 39 |
| soapbox | master | cc9e9759fd08 | 8/8 | OK | 2,940 | 74 | 65 |

The runtime checks parse all PHP files except tool-only configurations and dependency or cache directories. The legacy matrix includes PHP 7.4 and 8.0 through 8.6. The modern matrix includes PHP 8.2 through 8.6. Syntax checks alone do not exercise runtime behavior.

All five branches passed strict Composer validation, generated PHPUnit layout tests and separate PHPStan checks on the PHPUnit directories. A second sync reported no file changes. Each archive passed integrity checks, contained the expected top-level directory and xoops_version.php, and excluded the checked development files. The workflows were parsed as YAML and tested locally where possible. GitHub-hosted CI, SonarCloud, release publication and PR creation were not run in this round.

The strict module QA gate failed on all five in the first round. PHPStan counts include unresolved XOOPS symbols and limited stub coverage. Formatting and Rector counts are proposed changes, not applied fixes. No exceptions or baselines were generated to hide the results.

## Decisions before rollout

- extCal 25x declares PHP 7.1. Its manifest says 2.41.2, but the available migration file is extcal_2.40_migrate.yml. Verify the schema before changing its name or running migrations.
- Both 27x manifests target XOOPS 2.8.0-Alpha1. Confirm that floor before selecting a configured integration runtime.
- Soapbox master declares PHP 5.5 and XOOPS 2.5.9. Confirm the support policy before adopting the 25x Composer requirement.
- Done on 2026-12-31: the reviewed workflows are published with the tag v1.

## Working-copy checks

Six site boot and declared-table read checks passed through temporary adapters to the installed 25114 and 275test0 sites. Standalone calendar, GD and update checks passed where supplied, using the actual module directory names. The extCal 27x recurrence script passed 20 assertions with the local 2.8 test core. The extGallery 27x bridge smoke test passed for five tables using the local XOOPS 4 XMF autoloader. The first round used a 40x fixture. The later local pilots above exercised three real 40x modules.

| Site copy | PHP syntax | Expected XMF filename |
|---|---|---|
| extcal-25114 | Review | extcal_2_41_3_migrate.yml |
| extgallery-25114 | OK | extgallery_1_14_1_migrate.yml |
| soapbox-25114 | OK | OK |
| extcal-275test0 | OK | extcal_2_40_0_migrate.yml |
| extgallery-275test0 | OK | OK |
| soapbox-275test0 | OK | OK |

Two retired PEAR example tests (11Test.php and 18Test.php) in the extCal 25114 copy still fail parsing. No legacy files were removed. Filename checks flag missing expected paths and recognize the known extGallery Beta 1 override. They cannot prove the contents are safe for a database migration.

## Applying a pilot patch

Use only the matching clean upstream revision. Check with git apply --check first. For uncommitted work or a newer branch use the installer in preview mode instead. The patches contain development files and configuration only. They do not incorporate WAMP application changes.
