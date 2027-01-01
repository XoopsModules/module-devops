<?php

declare(strict_types=1);

// The easy way for module developers: set up, check or fix one module.
if (PHP_SAPI !== 'cli') {
    exit;
}
require_once __DIR__ . '/devops.php';

function say(string $text = ''): void
{
    echo $text, "\n";
}

function ask(string $question): string
{
    echo $question, ' ';
    $answer = fgets(STDIN);

    // A folder dropped into the window comes with quotation marks.
    return $answer === false ? '' : trim($answer, " \t\r\n\"'");
}

/** Git and Composer answer questions here, so a failure is an answer, too. */
function tryCommand(string $command, string $folder, bool $show = false): ?string
{
    putenv('COMPOSER_PROCESS_TIMEOUT=0');
    // The folder goes in as the working directory: names with % or ! would not survive in a command line.
    $process = proc_open($command . ' 2>&1', [STDIN, ['pipe', 'w']], $pipes, $folder);
    if (! is_resource($process)) {
        return null;
    }
    $output = '';
    while (! feof($pipes[1])) {
        $part = (string) fread($pipes[1], 8192);
        $output .= $part;
        if ($show) {
            echo $part;
        }
    }

    return proc_close($process) === 0 ? trim($output) : null;
}

/** The name on GitHub: the folder on this computer may have another one. */
function repositoryName(string $root): string
{
    foreach (['upstream', 'origin'] as $remote) {
        $url = tryCommand('git remote get-url ' . $remote, $root);
        if ($url !== null && preg_match('~([\w.-]+?)(?:\.git)?/?$~D', $url, $match) === 1) {
            return $match[1];
        }
    }

    return basename($root);
}

/** 25x, 27x, 28x or 40x */
function moduleProfile(string $root): ?string
{
    $minimum = moduleMinimums(textFile($root . '/xoops_version.php'))['xoops'] ?? '';

    return preg_match('/^(\d+)\.(\d+)/', $minimum, $parts) === 1 ? $parts[1] . $parts[2] . 'x' : null;
}

/** The branch that gets the changes. You may be working on another one, which then goes there as a pull request. */
function targetBranch(string $root): string
{
    $known = readJson(BASE . '/config/branches.json');
    $manifest = is_file($root . '/.xoops-devops.json') ? readJson($root . '/.xoops-devops.json') : [];
    $candidates = [
        (string) tryCommand('git branch --show-current', $root),
        is_string($manifest['branch'] ?? null) ? $manifest['branch'] : '',
        basename((string) tryCommand('git symbolic-ref refs/remotes/upstream/HEAD', $root)),
        basename((string) tryCommand('git symbolic-ref refs/remotes/origin/HEAD', $root)),
    ];
    foreach ($candidates as $branch) {
        if (! isset($known[$branch])) {
            continue;
        }
        // Your copy may still say "master" where the organization has "25x" by now.
        $profile = moduleProfile($root);
        if (in_array($branch, ['main', 'master'], true) && $profile !== null) {
            $heads = tryCommand('git ls-remote --heads https://github.com/XoopsModules/' . escapeshellarg(repositoryName($root)) . '.git', $root) ?? '';
            $names = preg_match_all('~refs/heads/(\S+)~', $heads, $found) > 0 ? $found[1] : [];
            if (! in_array($branch, $names, true) && in_array($profile, $names, true)) {
                say("On GitHub the branch for this version is called $profile, so the checks are set up for $profile.");

                return $profile;
            }
        }

        return $branch;
    }

    throw new RuntimeException('Please switch to the branch that gets the changes. It has one of these names: ' . implode(', ', array_keys($known)) . '.');
}

/** How many older findings PHPStan has in its lists. */
function knownFindings(string $root): int
{
    $sum = 0;
    foreach (['phpstan-baseline.neon', 'phpstan-tests-baseline.neon'] as $file) {
        preg_match_all('/^\s*count: (\d+)/m', textFile($root . '/' . $file), $counts);
        $sum += array_sum(array_map(intval(...), $counts[1]));
    }

    return $sum;
}

/** @param ?string $composer the text that composer.json will have */
function needsComposer(string $root, int $phpVersion, ?string $composer = null): void
{
    if (tryCommand('composer --version', $root) === null) {
        throw new RuntimeException('Composer is missing. Get it from https://getcomposer.org/download/ and start again.');
    }
    // PHPUnit 13 does not accept the very first PHP 8.4.
    if (PHP_VERSION_ID < max(80200, $phpVersion) || (PHP_VERSION_ID < 80401 && str_contains($composer ?? textFile($root . '/composer.json'), '"phpunit/phpunit": "^13'))) {
        throw new RuntimeException('This module needs a newer PHP than ' . PHP_VERSION . ' for its checks.');
    }
}

/** Also true when Composer stopped halfway the last time. */
function needsTools(string $root, string $folder): bool
{
    return ! is_dir($root . '/vendor/' . $folder) || is_file($root . '/.build/tools-unfinished');
}

function installTools(string $root): void
{
    say('Getting the tools. The first time takes a few minutes ...');
    // Update only the tools that come from here. The versions of your own libraries stay.
    $tools = [];
    foreach (array_keys(readJson($root . '/.xoops-devops.json')['composer']) as $key) {
        // Names of packages only: they go into a command.
        if (preg_match('~^/require-dev/([a-z0-9][\w.-]*/[a-z0-9][\w.-]*)$~iD', (string) $key, $name) === 1) {
            $tools[] = $name[1];
        }
    }
    $command = is_file($root . '/composer.lock') && $tools !== [] ? 'update ' . implode(' ', $tools) . ' --with-dependencies' : 'install';
    if (! is_dir($root . '/.build')) {
        mkdir($root . '/.build', 0777, true);
    }
    touch($root . '/.build/tools-unfinished');
    $done = tryCommand('composer ' . $command . ' --no-interaction --no-progress --quiet', $root, true);
    if ($done === null) {
        throw new RuntimeException("Composer could not get the tools. To see why, run this in the folder of the module:\n  composer $command");
    }
    unlink($root . '/.build/tools-unfinished');
}

function checkModule(string $root): int
{
    if (! is_file($root . '/.xoops-ci/all.php')) {
        say('This module has no checks yet. Choose "Set up" first.');

        return 1;
    }
    $manifest = readJson($root . '/.xoops-devops.json');
    needsComposer($root, (int) $manifest['phpVersion']);
    if (needsTools($root, 'phpstan')) {
        installTools($root);
    }

    return tryCommand('composer check', $root, true) === null ? 1 : 0;
}

function fixModule(string $root): int
{
    if (! is_file($root . '/.xoops-devops.json')) {
        return checkModule($root);
    }
    if (needsTools($root, 'friendsofphp')) {
        needsComposer($root, (int) readJson($root . '/.xoops-devops.json')['phpVersion']);
        installTools($root);
    }
    if (tryCommand('composer fix', $root, true) === null) {
        return 1;
    }
    say("\nDone. Only spaces, line breaks, unused imports and the like changed. Look at the result in Git before you commit it.");

    return 0;
}

function setUpModule(string $root, bool $yes): int
{
    $minimums = moduleMinimums(textFile($root . '/xoops_version.php'));
    if (! isset($minimums['xoops'], $minimums['php'])) {
        say("Please write in xoops_version.php what your module needs, for example:\n");
        say("    'min_xoops' => '2.7.0',\n    'min_php'   => '8.2',\n");
        say('Then start again. XOOPS shows these versions to the administrators, too.');

        return 1;
    }
    $branch = targetBranch($root);
    $repository = repositoryName($root);
    [$profile, $warnings, $conflicts, $changes] = plan($root, $branch, $repository, null);
    $matrix = readJson(BASE . '/profiles/' . $profile . '/profile.json')['matrix'];
    $floor = implode('.', array_slice(explode('.', $minimums['php']), 0, 2));
    $versions = array_filter($matrix, static fn(string $version): bool => version_compare($version, $floor, '>='));
    say("\nModule:  $repository, branch $branch");
    say('Needs:   XOOPS ' . $minimums['xoops'] . ', PHP ' . $minimums['php']);
    say('Checked: PHP ' . implode(', ', $versions) . "\n");
    foreach ($warnings as $warning) {
        say(match (true) {
            str_starts_with($warning, 'Preserved composer.json ') => 'Kept your own setting in composer.json: ' . substr($warning, 24),
            str_starts_with($warning, 'Removed ') => 'Goes away: ' . substr($warning, 8),
            str_starts_with($warning, 'Added ') => 'New: ' . substr($warning, 6),
            default => 'Please check: ' . $warning,
        });
    }
    if ($conflicts !== []) {
        say("You have your own version of these files, so nothing was changed:\n  " . implode("\n  ", $conflicts));
        say("\nRename or delete them to get the common version, then start again.");

        return 2;
    }
    /** @var array{phpVersion:int} $planned */
    $planned = json_decode($changes['.xoops-devops.json'] ?? textFile($root . '/.xoops-devops.json'), true, 512, JSON_THROW_ON_ERROR);
    needsComposer($root, $planned['phpVersion'], $changes['composer.json'] ?? null);
    if ($changes === []) {
        say('The files are up to date.');
    } else {
        $new = count(array_filter(array_keys($changes), static fn(string $file): bool => ! is_file($root . '/' . $file)));
        $gone = count(array_filter($changes, is_null(...)));
        say("$new new files, " . (count($changes) - $new - $gone) . ' changed' . ($gone > 0 ? ", $gone removed" : '') . ': only settings and standard files. The code of your module stays as it is.');
        if (tryCommand('git status --porcelain', $root) !== '') {
            say('You have changes that are not committed. Commit them first if you want to undo this step easily.');
        }
        $current = tryCommand('git branch --show-current', $root);
        if (! $yes && ! in_array(strtolower(ask('Go on? [Y/n]')), ['', 'y', 'yes'], true)) {
            say('Nothing was changed.');

            return 0;
        }
        // You may have edited a file or changed the branch while the question was open.
        if (tryCommand('git branch --show-current', $root) !== $current || plan($root, $branch, $repository, null) !== [$profile, $warnings, $conflicts, $changes]) {
            say('The module has changed in the meantime, so nothing was written. Please start again.');

            return 1;
        }
        applyPlan($root, $changes);
    }
    $manifest = readJson($root . '/.xoops-devops.json');
    if ($changes !== [] || needsTools($root, 'phpstan')) {
        installTools($root);
    }
    if (in_array($profile, ['28x', '40x'], true) && $manifest['allTypes'] !== true && hasAllTypes($root)) {
        [, , $conflicts, $changes] = plan($root, $branch, $repository, null, true);
        if ($conflicts !== []) {
            say('You changed a file in the meantime, so the rule for types stays off. Please start again: ' . implode(', ', $conflicts));

            return 2;
        }
        applyPlan($root, $changes);
    }
    rememberOldFindings($root);
    $result = checkModule($root);
    say($result === 0
        ? "\nReady. Commit the new files and push them. From then on, GitHub checks every change by itself."
        : "\nThe files are in place. Fix the points above, then commit and push. GitHub would show the same.");

    return $result;
}

/**
 * Is there a type at every function, property and constant? Then it stays that way from now on.
 * Other modules do not get the rule: its messages contain totals, so they cannot go on the list of older findings.
 */
function hasAllTypes(string $root): bool
{
    say('Looking if the code has types everywhere ...');
    if (is_link($root . '/.build') || (! is_dir($root . '/.build') && ! mkdir($root . '/.build'))) {
        throw new RuntimeException('Cannot use the folder .build');
    }
    foreach (['types.neon', 'types-baseline.neon'] as $file) {
        if (is_file($root . '/.build/' . $file) || is_link($root . '/.build/' . $file)) {
            unlink($root . '/.build/' . $file);
        }
    }
    $list = $root . '/.build/types-baseline.neon';
    $settings = "includes:\n    - ../phpstan.neon.dist\nparameters:\n    type_coverage:\n"
        . "        return: 100\n        param: 100\n        property: 100\n        constant: 100\n";
    if (file_put_contents($root . '/.build/types.neon', $settings) !== strlen($settings)) {
        throw new RuntimeException('Cannot write to the folder .build');
    }
    $done = tryCommand(escapeshellarg(PHP_BINARY) . ' vendor/bin/phpstan analyse --configuration=.build/types.neon --generate-baseline=.build/types-baseline.neon --allow-empty-baseline --memory-limit=512M --no-progress', $root);
    if ($done === null || ! is_file($list)) {
        say('That did not work, so the rule for types stays off. The check below shows if there is a problem.');

        return false;
    }
    preg_match_all('~possible (\w+) types, only \d+ ~', textFile($list), $found);
    if ($found[1] === []) {
        say('Yes. From now on the check tells you when one is missing.');

        return true;
    }
    say('Not yet, some are missing (' . implode(', ', array_unique($found[1])) . '). That is fine. When they are complete, choose "Set up" again, and the check keeps them complete.');

    return false;
}

/** Old modules have old findings. They go on a list once, so that only new ones stop you. */
function rememberOldFindings(string $root): void
{
    $empty = textFile(BASE . '/phpstan-baseline.neon');
    $files = ['phpstan-baseline.neon', 'phpstan-tests-baseline.neon'];
    foreach ($files as $file) {
        if (textFile($root . '/' . $file) !== $empty) {
            return;
        }
    }
    say('Looking for older mistakes in the code ...');
    // Written for a clean module, too: later mistakes must not end up on the list when somebody sets up again.
    if (tryCommand('composer analyse:baseline', $root) === null) {
        // Both lists or none, so that the next set-up tries again. The check that follows shows the problem.
        foreach ($files as $file) {
            file_put_contents($root . '/' . $file, $empty);
        }

        return;
    }
    if (knownFindings($root) === 0) {
        return;
    }
    say(knownFindings($root) . ' older findings are now on a list (phpstan-baseline.neon). They do not stop you, only new ones do.');
}

/** @param list<string> $arguments */
function easyWay(array $arguments): int
{
    $yes = in_array('--yes', $arguments, true);
    $arguments = array_values(array_diff($arguments, ['--yes']));
    $actions = ['1' => 'setup', '2' => 'check', '3' => 'fix'];
    $action = in_array($arguments[0] ?? '', $actions, true) ? array_shift($arguments) : null;
    $folder = $arguments[0] ?? (is_file('xoops_version.php') ? '.' : ask("Which module?\nDrag its folder into this window and press Enter:"));
    $root = realpath($folder);
    if ($root === false || ! is_file($root . '/xoops_version.php')) {
        throw new RuntimeException('There is no XOOPS module in this folder: ' . $folder);
    }
    $root = str_replace('\\', '/', $root);
    if ($action === null) {
        say("\n" . basename($root) . ": what do you want to do?\n");
        say("  1  Set up the checks, or update them\n  2  Check the module\n  3  Fix the formatting\n");
        $action = $actions[ask('Number:')] ?? null;
    }

    return match ($action) {
        'setup' => setUpModule($root, $yes),
        'check' => checkModule($root),
        'fix' => fixModule($root),
        default => 0,
    };
}

if (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 1) === []) {
    try {
        exit(easyWay(array_slice($argv, 1)));
    } catch (Throwable $e) {
        say("\n" . $e->getMessage());
        exit(2);
    }
}
