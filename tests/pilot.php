<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit;
}
require __DIR__ . '/../bin/devops.php';

function checkPilot(bool $ok, string $message): void
{
    if (! $ok) {
        throw new RuntimeException($message);
    }
}

foreach (['master' => '40x', 'main' => '27x', '25x' => '25x', '27x' => '27x', '28x' => '28x', '40x' => '40x'] as $branch => $id) {
    $root = str_replace('\\', '/', sys_get_temp_dir()) . '/xoops-fixture-' . bin2hex(random_bytes(8));
    mkdir($root . '/class', 0700, true);
    $profile = readJson(BASE . "/profiles/$id/profile.json");
    if ($branch === 'main') {
        $profile['xoops'] = '2.7.4';
        $profile['php'] = '8.4';
        mkdir($root . '/src');
        file_put_contents($root . '/src/Post.php', '<?php namespace XmfBlog; class Post {}');
    }
    $version = "<?php\n\$modversion['version'] = '1.0.0';\n\$modversion['min_php'] = '{$profile['php']}';\n\$modversion['min_xoops'] = '{$profile['xoops']}';\n";
    file_put_contents($root . '/xoops_version.php', $version);
    if ($branch !== 'main') {
        file_put_contents($root . '/class/Helper.php', '<?php namespace XoopsModules\Demo;');
    }
    file_put_contents($root . '/.gitignore', "keep-this\n");
    file_put_contents($root . '/composer.json', '{"require":{"psr/log":"^3"},"scripts":{"local":"php hello.php"}}');
    file_put_contents($root . '/phpstan-baseline.neon', '# user rules');
    [$profileId, $warnings, $conflicts, $files] = plan($root, $branch, 'demo', null);
    checkPilot($profileId === $id && $warnings === [] && $conflicts === [], 'Incorrect profile: ' . $branch);
    checkPilot(! is_file($root . '/.xoops-devops.json'), 'Preview wrote to module');
    checkPilot(! isset($files['README.md']) && ! isset($files['phpstan-baseline.neon']), 'Protected files');
    checkPilot(str_contains($files['.gitignore'], 'keep-this'), 'Lost gitignore rules');
    checkPilot(str_contains($files['rector.php'], 'PHP_' . str_replace('.', '', $profile['php'])), 'Wrong Rector target');
    checkPilot(str_contains($files['.github/workflows/ci.yml'], "branches: ['$branch']"), 'Wrong trigger');
    $strict = in_array($id, ['28x', '40x'], true);
    checkPilot(str_contains($files['phpstan.neon.dist'], 'level: 8') === $strict && str_contains($files['phpstan.neon.dist'], 'allRules: false') !== $strict, 'Wrong PHPStan rules');
    checkPilot(! isset($files['.github/workflows/release-tar-gz.yml']), 'Distributed central workflow');
    applyPlan($root, $files);
    $composer = readJson($root . '/composer.json');
    checkPilot($composer['require']['psr/log'] === '^3' && isset($composer['scripts']['local']), 'Composer merge');
    $newer = str_contains($files['.github/workflows/ci.yml'], '["8.4"');
    checkPilot($composer['require-dev']['phpunit/phpunit'] === ($newer ? '^13.5' : '^11.5'), 'Wrong PHPUnit for ' . $branch);
    if ($branch === 'main') {
        checkPilot($composer['autoload']['psr-4']['XmfBlog\\'] === 'src/', 'Source mapping');
        checkPilot($composer['require']['php'] === '>=8.4', 'Declared PHP floor');
        checkPilot(str_contains($files['.github/workflows/ci.yml'], '["8.4","8.5","8.6"]'), 'PHP matrix');
        checkPilot(runCommand([PHP_BINARY, '.xoops-ci/check.php', 'release'], $root) === '<!-- min_xoops: 2.7.4, min_php: 8.4 -->', 'Release requirements');
    }
    if ($branch === '28x' || $branch === '40x') {
        $expected = $branch === '28x' ? '^1.8@beta' : '^2.0@alpha';
        checkPilot($composer['require-dev']['xoops/xmf'] === $expected, 'Wrong XMF for ' . $branch);
        if (PHP_VERSION_ID >= 80400) {
            runCommand([PHP_BINARY, '.xoops-ci/check.php', 'module'], $root);
        }
        foreach (['xoops' => '2.5.11', 'php' => '7.4'] as $type => $invalid) {
            $bad = str_replace($profile[$type], $invalid, $version);
            file_put_contents($root . '/xoops_version.php', $bad);
            $process = proc_open([PHP_BINARY, '.xoops-ci/check.php', 'module'], [2 => ['pipe', 'w']], $pipes, $root);
            if (! is_resource($process)) {
                throw new RuntimeException('Unable to start module check');
            }
            $error = stream_get_contents($pipes[2]);
            fclose($pipes[2]);
            checkPilot(proc_close($process) === 1 && str_contains((string) $error, 'min_' . $type), 'Accepted wrong min_' . $type);
        }
        file_put_contents($root . '/xoops_version.php', $version);
    }
    [, , $conflicts, $files] = plan($root, $branch, 'demo', null);
    checkPilot($conflicts === [] && $files === [], 'Second run produced changes');
    if ($branch === 'main') {
        $output = runCommand([PHP_BINARY, BASE . '/bin/devops.php', '--module=' . $root, '--repo=demo', '--branch=main', '--verify'], $root);
        checkPilot(json_decode($output, true, 512, JSON_THROW_ON_ERROR)['status'] === 'current', 'Silent CLI');
        checkPilot(moduleMinimums("<?php \$modversion['min_xoops'] = '2.5.11.4';") === ['xoops' => '2.5.11.4'], 'Patch floor');
        checkPilot(moduleMinimums("<?php // ['min_xoops'] = '2.5.11';\n") === [], 'Commented metadata');
    }
    file_put_contents($root . '/rector.php', '// custom', FILE_APPEND);
    [, , $conflicts] = plan($root, $branch, 'demo', null);
    checkPilot($conflicts === ['rector.php'], 'Local edit went unnoticed');
    checkPilot(textFile($root . '/xoops_version.php') === $version, 'Modified runtime');
    echo "$branch -> $id OK\n";
}

// A write that fails takes back the files before it.
$root = str_replace('\\', '/', sys_get_temp_dir()) . '/xoops-fixture-' . bin2hex(random_bytes(8));
mkdir($root . '/blocked', 0700, true);
file_put_contents($root . '/old.txt', 'old');
$failed = false;

try {
    @applyPlan($root, ['old.txt' => 'changed', 'new.txt' => 'new', 'blocked' => 'a folder has this name']);
} catch (RuntimeException) {
    $failed = true;
}
checkPilot($failed && textFile($root . '/old.txt') === 'old' && ! is_file($root . '/new.txt'), 'Failed write left mixed files');
echo "failed write OK\n";
