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
    $files = array_filter($files, is_string(...));
    checkPilot($profileId === $id && $warnings === [] && $conflicts === [], 'Incorrect profile: ' . $branch);
    checkPilot(! is_file($root . '/.xoops-devops.json'), 'Preview wrote to module');
    checkPilot(! isset($files['README.md']) && ! isset($files['phpstan-baseline.neon']), 'Protected files');
    checkPilot(str_contains($files['.gitignore'], 'keep-this'), 'Lost gitignore rules');
    checkPilot(str_contains($files['rector.php'], 'PHP_' . str_replace('.', '', $profile['php'])), 'Wrong Rector target');
    checkPilot(str_contains($files['.github/workflows/ci.yml'], "branches: ['$branch']"), 'Wrong trigger');
    $strict = in_array($id, ['28x', '40x'], true);
    checkPilot(str_contains($files['phpstan.neon.dist'], 'level: 8') === $strict && str_contains($files['phpstan.neon.dist'], 'allRules: false') !== $strict, 'Wrong PHPStan rules');
    checkPilot(str_contains($files['phpstan.neon.dist'], "type_coverage:\n        return: 0\n") === $strict && str_contains($files['composer.json'], 'type-coverage') === $strict, 'Types measured in the wrong branch');
    $all = readJson(BASE . "/profiles/$id/profile.json");
    $meta = ['allTypes' => true] + json_decode((string) $files['.xoops-devops.json'], true, 512, JSON_THROW_ON_ERROR);
    /** @var array{php:string,xoops:string,matrix:list<string>} $all */
    $typed = generatedFiles($meta, $all);
    checkPilot(str_contains($typed['phpstan.neon.dist'], 'return: 100') === $strict && ! str_contains($typed['phpstan-tests.neon.dist'], 'return: 100'), 'Rule for types');
    $typed = plan($root, $branch, 'demo', null, true)[3];
    checkPilot(str_contains((string) $typed['.xoops-devops.json'], '"allTypes": true') && str_contains((string) $typed['phpstan.neon.dist'], 'return: 100') === $strict, 'Rule for types in the plan');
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

// Old standard files give way to the common ones, own rules stay.
$root = str_replace('\\', '/', sys_get_temp_dir()) . '/xoops-fixture-' . bin2hex(random_bytes(8));
mkdir($root . '/assets/01', 0700, true);
mkdir($root . '/00', 0700);
$write = static function (array $files) use ($root): void {
    foreach ($files as $file => $text) {
        file_put_contents($root . '/' . $file, $text);
    }
};
$write([
    'xoops_version.php' => "<?php\n\$modversion['version'] = '1.0.0';\n\$modversion['min_xoops'] = '2.7.0';\n\$modversion['min_php'] = '8.2';\n\$modversion['license'] = 'GNU GPL 2.0 or later';\n",
    '.gitignore' => "# no backup files, editor temp\r\n*~\r\n.idea/\r\n",
    '.gitattributes' => "# Auto detect text files and perform LF normalization\n* text=auto\n*.pdf\t diff=astextplain\n/mine export-ignore\n",
    '.scrutinizer.yml' => "build:\n  nodes:\n    analysis:\n      dependencies:\n        after:\n          - git clone --depth=1 https://github.com/XOOPS/XoopsCore25\n          - git clone --depth=1 https://github.com/mambax7/tag\n          - git clone https://github.com/tad0616/tadtools.git\n",
    '.codeclimate.yml' => 'x', 'phpstan.neon' => "includes:\n    - ../../phpstan.neon\n",
    'README.md' => "# Demo\n[![Badge](https://codeclimate.com/github/x/badges/gpa.svg)](https://codeclimate.com/github/x)\n[![Climate](https://img.shields.io/codeclimate/maintainability/x.svg?style=flat)](https://codeclimate.com/github/x)\n[![Score](https://example.org/s.svg)](https://codeclimate.com/github/x)\n[![Own](https://example.org/a.svg)](https://example.org)\nText\n",
    '00/secret.txt' => 'x', 'assets/01/picture.txt' => 'x',
]);
runCommand(['git', 'init', '-q'], $root);
runCommand(['git', 'add', '-f', '.'], $root);
[, $warnings, $conflicts, $changes] = plan($root, '27x', 'demo', null);
checkPilot($conflicts === [], 'Old files are no conflict');
applyPlan($root, $changes);
checkPilot(str_starts_with(textFile($root . '/.gitignore'), "# BEGIN xoops-devops\n") && str_contains(textFile($root . '/.gitignore'), "\n00/\n01/\n02/\n") && ! str_contains(textFile($root . '/.gitignore'), 'editor temp'), 'Old ignore rules');
checkPilot(str_contains(textFile($root . '/.gitattributes'), "/mine export-ignore\n") && str_contains(textFile($root . '/.gitattributes'), 'BEGIN xoops-devops'), 'Own rule lost');
checkPilot(! is_file($root . '/.codeclimate.yml') && ! is_file($root . '/phpstan.neon'), 'Old file stayed');
$scrutinizer = textFile($root . '/.scrutinizer.yml');
checkPilot(str_contains($scrutinizer, '--branch 2.7.x https://github.com/XOOPS/xoops xoops-core') && str_contains($scrutinizer, 'php: "8.2"') && str_contains($scrutinizer, "tad0616/tadtools tadtools\n") && str_contains($scrutinizer, "    - tadtools/*\n") && ! str_contains($scrutinizer, 'tag') && ! str_contains($scrutinizer, 'XoopsCore25'), 'Scrutinizer of 27x');
foreach (['25x' => ['--branch 2.5.x', '7.4', false], '28x' => ['--branch 2.8.x', '8.4', true], '40x' => ['cp stubs/xoops.stub', '8.4', true]] as $id => [$core, $php, $composer]) {
    $text = scrutinizerFile($root, $id, $php, '', 'demo');
    checkPilot(str_contains($text, $id === '25x' ? 'default-bionic' : 'default-jammy') && str_contains($text, $core) && str_contains($text, 'php: "' . $php . '"') && str_contains($text, 'composer update') === $composer && ! str_contains($text, 'STEPS') && ! str_contains($text, 'PATHS'), 'Scrutinizer of ' . $id);
}
file_put_contents($root . '/tag.php', "<?php\nuse XoopsModules\\Tag\\Helper;\n");
checkPilot(str_contains(scrutinizerFile($root, '27x', '8.2', '', 'demo'), 'XoopsModules/tag tag'), 'Module Tag for Scrutinizer');
checkPilot(! str_contains(scrutinizerFile($root, '27x', '8.2', '', 'tag'), 'XoopsModules/tag'), 'Module Tag reads itself');
checkPilot(str_contains(scrutinizerFile($root, '27x', '8.2', "- git clone -b dev --depth=1 https://github.com/x/helper.git\n", 'demo'), 'git clone --depth=1 --branch dev https://github.com/x/helper helper'), 'Branch of another module lost');
$text = scrutinizerFile($root, '27x', '8.2', "- git clone https://github.com/x/first && git clone https://github.com/x/second\n", 'demo');
checkPilot(str_contains($text, 'x/first first') && str_contains($text, 'x/second second'), 'Two modules in one line');
unlink($root . '/tag.php');
checkPilot(isOldScrutinizer("checks:\n    php: true\n") && ! isOldScrutinizer("build:\n  nodes: {}\n"), 'Old Scrutinizer file');
checkPilot(textFile($root . '/README.md') === "# Demo\n[![Own](https://example.org/a.svg)](https://example.org)\nText\n", 'Badge in README');
checkPilot(str_contains(textFile($root . '/LICENSE'), 'GNU GENERAL PUBLIC LICENSE'), 'LICENSE missing');
checkPilot(str_contains(implode("\n", $warnings), 'for example 00/secret.txt'), 'Private folder not named');
checkPilot(privateFiles($root) === ['00/secret.txt'], 'Folder 01 of the module taken for a private one');
checkPilot(privateFiles($root . '/assets') === ['01/picture.txt'], 'Module inside of a larger checkout');
mkdir($root . '/02');
file_put_contents($root . '/02/é.txt', 'x');
runCommand(['git', 'add', '-f', '02'], $root);
checkPilot(privateFiles($root) === ['00/secret.txt', '02/é.txt'], 'Private file with a special letter');
runCommand(['git', 'rm', '-q', '-f', '-r', '02'], $root);
[, $warnings, $conflicts, $changes] = plan($root, '27x', 'demo', null);
checkPilot($conflicts === [] && $changes === [] && count($warnings) === 1, 'Second run of the clean-up');
runCommand(['git', 'add', '-f', '.'], $root);
runCommand(['git', '-c', 'user.name=x', '-c', 'user.email=x@example.org', 'commit', '-qm', 'x'], $root);
runCommand(['git', 'archive', '--format=zip', '-o', $root . '/x.zip', 'HEAD'], $root);
$zip = textFile($root . '/x.zip');
checkPilot(str_contains($zip, 'assets/01/picture.txt') && ! str_contains($zip, '00/secret.txt'), 'Folders in the ZIP');
echo "standard files OK\n";
