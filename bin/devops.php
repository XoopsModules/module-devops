<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit;
}
const BASE = __DIR__ . '/..';
require_once BASE . '/common/requirements.php';
const RELEASE = '1.5.0';

/**
 * @return array<mixed>
 */
function readJson(string $path): array
{
    return json_decode(textFile($path), true, 512, JSON_THROW_ON_ERROR);
}

/**
 * @param array<string,mixed> $data
 */
function encodeJson(array $data): string
{
    return json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . "\n";
}

function textFile(string $path): string
{
    $text = file_get_contents($path);
    if ($text === false) {
        throw new RuntimeException("Cannot read $path");
    }

    return str_replace("\r\n", "\n", $text);
}

/**
 * @param list<string> $args
 */
function runCommand(array $args, string $cwd): string
{
    $proc = proc_open($args, [1 => ['pipe', 'w'], 2 => STDERR], $pipes, $cwd);
    if (! is_resource($proc)) {
        throw new RuntimeException('Cannot start ' . $args[0]);
    }
    $output = stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    if (proc_close($proc) !== 0) {
        throw new RuntimeException('Command failed: ' . implode(' ', $args));
    }

    return trim($output);
}

/**
 * @param array<string,mixed> $meta
 * @param array{php:string,xoops:string,matrix:list<string>} $profile
 * @return array<string,string>
 */
function generatedFiles(array $meta, array $profile): array
{
    $id = $meta['profile'];
    $php = str_replace('.', '', $profile['matrix'][0]);
    $files = [];
    foreach (['.editorconfig', '.php-cs-fixer.dist.php', 'phpstan-bootstrap.php', 'phpstan.neon.dist', 'phpunit.xml.dist',
        'rector.php', 'tests/bootstrap.php', 'tests/helpers/RequiresXoops.php',
        'tests/helpers/detect-dirname.php', '.github/dependabot.yml'] as $path) {
        $files[$path] = str_replace(['core27', 'XoopsCore27', '8.2+', '1.1.0'], [$id, 'XOOPS ' . $profile['xoops'], $profile['php'] . '+', RELEASE], textFile(BASE . '/' . $path));
    }
    $files['phpstan.neon.dist'] = str_replace('phpVersion: 80200', 'phpVersion: ' . $meta['phpVersion'], $files['phpstan.neon.dist']);
    // PHPUnit 11 itself requires PHP 8.2, even when the shipped module supports PHP 7.4.
    $files['phpstan-tests.neon.dist'] = str_replace(
        'phpVersion: 80200',
        'phpVersion: ' . max(80200, $meta['phpVersion']),
        textFile(BASE . '/phpstan.neon.dist')
    );
    $files['phpstan-tests.neon.dist'] = str_replace("    paths:\n        - .\n", "    paths:\n        - tests/Unit\n        - tests/Integration\n", $files['phpstan-tests.neon.dist']);
    $files['phpstan-tests.neon.dist'] = str_replace(['phpstan-baseline.neon', '.build/phpstan'], ['phpstan-tests-baseline.neon', '.build/phpstan-tests'], $files['phpstan-tests.neon.dist']);
    $files['phpstan.neon.dist'] = str_replace('        - tests/bootstrap.php (?)', "        - tests/Unit (?)\n        - tests/Integration (?)\n        - tests/bootstrap.php (?)", $files['phpstan.neon.dist']);
    foreach (['phpstan.neon.dist', 'phpstan-tests.neon.dist'] as $config) {
        $files[$config] = str_replace('        - common/requirements.php', '        - tests/helpers/RequiresXoops.php', $files[$config]);
    }
    $files['phpstan.neon.dist'] = str_replace('        - tests/unit-bootstrap.php (?)', "        - tests/helpers/RequiresXoops.php (?)\n        - tests/unit-bootstrap.php (?)", $files['phpstan.neon.dist']);
    $files['rector.php'] = str_replace(['PHP_82', 'php82:'], ['PHP_' . $php, 'php' . $php . ':'], $files['rector.php']);
    // Generated from the real core by build-stubs.php. XMF comes from Composer, for 2.5 it is part of the core.
    $files['stubs/xoops.stub'] = textFile(BASE . '/stubs/' . $id . '.stub');
    foreach (['phpstan.neon.dist', 'phpstan-tests.neon.dist'] as $config) {
        $files[$config] = str_replace('stubs/27x.stub', 'stubs/xoops.stub', $files[$config]);
        if (in_array($id, ['25x', '27x'], true)) {
            // Modules with a history: only real mistakes, no questions of style such as == or empty().
            $files[$config] = str_replace('    level: 8', "    level: 5\n    strictRules:\n        allRules: false", $files[$config]);
        } else {
            // The set-up switches this on for a module that has a type everywhere. In the tests it is always off.
            $percent = $meta['allTypes'] === true && $config === 'phpstan.neon.dist' ? 100 : 0;
            $types = implode('', array_map(static fn(string $kind): string => "        $kind: $percent\n", ['return', 'param', 'property', 'constant']));
            $files[$config] = str_replace("    level: 8\n", "    level: 8\n    # Percent of the places with a type in the code. A type in a comment does not count, and tests do not need one.\n    type_coverage:\n" . $types, $files[$config]);
        }
    }
    if ($id === '25x') {
        // The modern XOOPS set can rewrite queries to exec(), absent on 2.5.
        $files['rector.php'] = (string) preg_replace('~    // XOOPS-specific.*?->withSets.*?\n~s', '', $files['rector.php']);
        $files['rector.php'] = str_replace("use Xoops\\Rector\\Set\\XoopsSetList;\n", '', $files['rector.php']);
    }
    $files['phpunit.xml.dist'] = str_replace('>bin</directory>', '>' . $meta['source'] . '</directory>', $files['phpunit.xml.dist']);
    $files['tests/Unit/ModuleMetadataTest.php'] = str_replace('XoopsModules\\Yourmodule', $meta['namespace'], textFile(BASE . '/common/ModuleMetadataTest.php'));
    $files['tests/Integration/.gitkeep'] = '';
    foreach (['all', 'check', 'integration', 'requirements'] as $script) {
        $files['.xoops-ci/' . $script . '.php'] = textFile(BASE . '/common/' . $script . '.php');
    }
    $files['.xoops-ci/check.php'] = strtr($files['.xoops-ci/check.php'], [
        'EMPTY_BASELINE_HASH' => hash('sha256', textFile(BASE . '/phpstan-baseline.neon')),
        'EXPECTED_XOOPS' => $profile['xoops'],
        'EXPECTED_PHP' => $profile['php'],
    ]);
    foreach (['ci', 'release', 'sonar'] as $job) {
        if ($job === 'sonar' && $meta['sonar'] !== true) {
            continue;
        }
        $files['.github/workflows/' . $job . '.yml'] = strtr(textFile(BASE . "/common/$job.yml"), [
            'PHP_MATRIX' => json_encode($profile['matrix']), 'PROFILE' => $id, 'BRANCH' => $meta['branch'], 'REF_VERSION' => $meta['workflowRef'],
        ]);
    }
    if ($meta['sonar'] === true) {
        $files['sonar-project.properties'] = str_replace('module-devops', $meta['module'], textFile(BASE . '/sonar-project.properties'));
    }

    return $files;
}

/**
 * @param array<string,mixed> $meta
 * @param array{php:string,xoops:string,matrix:list<string>} $profile
 * @return array<string,mixed>
 */
function composerDefaults(array $meta, array $profile): array
{
    $c = readJson(BASE . '/composer.json');
    $name = $meta['module'];
    $ns = $meta['namespace'] . '\\';
    $c['name'] = 'xoopsmodules/' . strtolower((string) $name);
    $c['description'] = "XOOPS $name module";
    $c['type'] = 'xoops-module';
    $c['require']['php'] = '>=' . $profile['php'];
    $c['autoload']['psr-4'] = [$ns => $meta['source'] . '/'];
    $c['autoload-dev']['psr-4'] = [$ns . 'Tests\\' => 'tests/'];
    foreach ($c['support'] as &$url) {
        $url = str_replace('module-devops', $meta['repository'], $url);
    }
    unset($url);
    if ($meta['profile'] === '25x') {
        unset($c['require-dev']['xoops/rector-xoops']);
    }
    // PHPUnit 13 needs PHP 8.4. Modules for older versions stay on 11, which runs on 8.2, too.
    if ($meta['phpVersion'] >= 80400) {
        $c['require-dev']['phpunit/phpunit'] = '^13.5';
    }
    if (in_array($meta['profile'], ['28x', '40x'], true)) {
        $c['require-dev']['tomasvotruba/type-coverage'] = '^2.5';
    }
    $xmf = ['27x' => '^1.6', '28x' => '^1.8@beta', '40x' => '^2.0@alpha'][$meta['profile']] ?? null;
    if ($xmf !== null) {
        $c['require-dev']['xoops/xmf'] = $xmf;
    }
    // The other libraries of the core, only when the module uses them
    foreach ($meta['libraries'] as $library => $version) {
        $c['require-dev'][$library] = $version;
    }
    $s = &$c['scripts'];
    // Name the files: an old phpstan.neon or phpunit.xml in the module would win otherwise.
    $s['analyse'] = 'phpstan analyse --configuration=phpstan.neon.dist --memory-limit=512M';
    $s['cs:check'] = 'php-cs-fixer fix --config=.php-cs-fixer.dist.php --dry-run --diff';
    $s['cs:fix'] = 'php-cs-fixer fix --config=.php-cs-fixer.dist.php';
    $s['test'] = 'phpunit --configuration=phpunit.xml.dist';
    $s['test:unit'] = $s['test'] . ' --testsuite Unit';
    $s['test:coverage'] = $s['test'] . ' --coverage-clover=.build/coverage/clover.xml';
    $s['analyse:tests'] = 'phpstan analyse --configuration=phpstan-tests.neon.dist --memory-limit=512M';
    $s['analyse:baseline'] = ['@php .xoops-ci/check.php baseline', $s['analyse:baseline'] . ' --allow-empty-baseline',
        'phpstan analyse --configuration=phpstan-tests.neon.dist --generate-baseline=phpstan-tests-baseline.neon --memory-limit=512M --allow-empty-baseline'];
    // The two commands that a developer needs. The others are the single steps.
    $s['check'] = ['Composer\\Config::disableProcessTimeout', '@php .xoops-ci/all.php'];
    $s['fix'] = '@cs:fix';
    $s['lint'] = '@php .xoops-ci/check.php lint';
    $s['check:module'] = '@php .xoops-ci/check.php module';
    $s['test:integration'] = '@php .xoops-ci/integration.php';
    $s['test:integration:suite'] = $s['test'] . ' --testsuite Integration --fail-on-skipped --fail-on-empty-test-suite';
    $s['qa'] = ['@lint', '@check:module', '@cs:check', '@analyse', '@analyse:tests', '@rector', '@test:unit'];

    return $c;
}

// Only update individual keys previously installed by this tool.
/**
 * @param array<string,mixed> $current
 * @param array<string,mixed> $defaults
 * @param array<string,string> $prior
 * @param array<string,string> $managed
 * @param list<string> $warnings
 */
function mergeComposer(array &$current, array $defaults, array $prior, array &$managed, array &$warnings, string $prefix = ''): void
{
    foreach ($defaults as $key => $value) {
        $path = $prefix . '/' . $key;
        if (is_array($value) && ! array_is_list($value)) {
            $current[$key] ??= [];
            if (! is_array($current[$key])) {
                throw new RuntimeException("Cannot merge composer.json $path");
            }
            mergeComposer($current[$key], $value, $prior, $managed, $warnings, $path);
        } elseif (! array_key_exists($key, $current) || ($prior[$path] ?? '') === hash('sha256', serialize($current[$key]))) {
            $current[$key] = $value;
            $managed[$path] = hash('sha256', serialize($value));
        } elseif ($value !== $current[$key] && ! in_array($path, ['/description', '/name', '/license', '/type', '/homepage'], true)) {
            $warnings[] = 'Preserved composer.json ' . $path;
        }
    }
}

/**
 * @param array<string,mixed> $mapping
 * @return array{string,string}
 */
function moduleLayout(string $root, array $mapping, string $name): array
{
    foreach ($mapping as $prefix => $path) {
        if (is_string($path) && in_array(rtrim($path, '/'), ['src', 'class'], true)) {
            return [rtrim($path, '/'), rtrim($prefix, '\\')];
        }
    }
    foreach (['src', 'class'] as $dir) {
        $matches = glob("$root/$dir/*.php");
        foreach ($matches === false ? [] : $matches as $file) {
            if (! is_link($file) && 1 === preg_match('~(?:^|<\?php)\s*namespace\s+([\w\\\\]+)\s*[;{]~m', textFile($file), $match)) {
                return [$dir, $match[1]];
            }
        }
    }

    return [is_dir($root . '/class') ? 'class' : 'src', 'XoopsModules\\' . ucfirst($name)];
}

/** @return Generator<string> the PHP code of the module, file by file */
function moduleCode(string $root): Generator
{
    $files = new RecursiveIteratorIterator(new RecursiveCallbackFilterIterator(
        new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
        static fn(SplFileInfo $file): bool => ! $file->isLink() && ! in_array($file->getFilename(), ['.git', '.build', 'vendor', 'node_modules', 'stubs'], true)
    ));
    foreach ($files as $file) {
        if ($file instanceof SplFileInfo && $file->getExtension() === 'php') {
            yield textFile($file->getPathname());
        }
    }
}

/**
 * The libraries of the core that the module uses, with the version for Composer.
 *
 * @return array<string,string>
 */
function usedLibraries(string $root): array
{
    $found = [];
    foreach (moduleCode($root) as $code) {
        foreach (['Xoops\\ModuleTools' => ['xoops/moduletools', '^1.14'], 'Xoops\\Helpers' => ['xoops/helpers', '^1.2']] as $namespace => [$library, $version]) {
            if (str_contains($code, $namespace)) {
                $found[$library] = $version;
            }
        }
    }
    ksort($found);

    return $found;
}

/**
 * @return array{string,list<string>,list<string>,array<string,?string>} a file without a text goes away
 */
function plan(string $root, string $branch, string $repo, ?string $profileId, ?bool $allTypes = null): array
{
    $moduleFile = $root . '/xoops_version.php';
    if (! is_file($moduleFile) || is_link($moduleFile)) {
        throw new RuntimeException('No regular xoops_version.php');
    }
    $manifest = $root . '/.xoops-devops.json';
    $prior = is_file($manifest) ? readJson($manifest) : [];
    if (($prior['managed'] ?? true) !== true) {
        throw new RuntimeException('Management disabled');
    }
    $branches = readJson(BASE . '/config/branches.json');
    $overrides = readJson(BASE . '/config/overrides.json');
    $version = textFile($moduleFile);
    $minimums = moduleMinimums($version);
    $id = $profileId ?? $overrides[$repo . ':' . $branch] ?? $branches[$branch] ?? null;
    if ($id === 'auto') {
        if (1 !== preg_match('/^(\d+)\.(\d+)\b/', $minimums['xoops'] ?? '', $parts)) {
            throw new RuntimeException('Cannot determine min_xoops. Specify --profile explicitly.');
        }
        $id = $parts[1] . $parts[2] . 'x';
    }
    if (! in_array($id, ['25x', '27x', '28x', '40x'], true) || 1 !== preg_match('/^[a-zA-Z0-9_.-]+$/D', $branch)) {
        throw new RuntimeException('Unsupported branch or profile: ' . $branch);
    }
    if (isset($prior['profile']) && $prior['profile'] !== $id && $profileId === null) {
        throw new RuntimeException('Profile changed. Review and pass --profile explicitly.');
    }
    /** @var array{php:string,xoops:string,matrix:list<string>} $profile */
    $profile = readJson(BASE . "/profiles/$id/profile.json");
    $composer = is_file($root . '/composer.json') ? readJson($root . '/composer.json') : [];
    preg_match('~[\'"]dirname[\'"]\s*(?:\]\s*=|=>)\s*[\'"]([\w-]+)[\'"]~', $version, $match);
    $name = $prior['module'] ?? $match[1] ?? $repo;
    $original = $composer;
    // Re-detect generated namespaces on upgrade. Keep all user-owned mappings.
    foreach (['autoload', 'autoload-dev'] as $section) {
        foreach ($composer[$section]['psr-4'] ?? [] as $prefix => $path) {
            if (($prior['composer']["/$section/psr-4/$prefix"] ?? null) === hash('sha256', serialize($path))) {
                unset($composer[$section]['psr-4'][$prefix]);
            }
        }
    }
    [$source, $namespace] = moduleLayout($root, $composer['autoload']['psr-4'] ?? [], $name);
    $meta = $prior + ['module' => $name, 'workflowRef' => 'v1', 'sonar' => false, 'allTypes' => false];
    if ($allTypes !== null) {
        $meta['allTypes'] = $allTypes;
    }
    $meta['namespace'] = $namespace;
    if (1 !== preg_match('/^[a-zA-Z0-9_-]+$/D', (string) $name) || 1 !== preg_match('/^[a-zA-Z0-9_.-]+$/D', $repo)
        || 1 !== preg_match('~^[a-zA-Z_]\w*(?:\\\\[a-zA-Z_]\w*)*$~D', $meta['namespace']) || 1 !== preg_match('/^(?:v\d+|[a-f0-9]{40})$/D', (string) $meta['workflowRef'])) {
        throw new RuntimeException('Invalid module, repository, namespace or workflow reference');
    }
    if (isset($minimums['php']) && version_compare($minimums['php'], $profile['php'], '>')) {
        $floor = implode('.', array_slice(explode('.', $minimums['php']), 0, 2));
        $profile['matrix'] = array_values(array_filter($profile['matrix'], static fn(string $v): bool => version_compare($v, $floor, '>=')));
        if ($profile['matrix'] === []) {
            throw new RuntimeException('No supported PHP runtime meets min_php');
        }
        $profile['php'] = $minimums['php'];
    }
    [$major, $minor, $patch] = array_pad(explode('.', (string) $profile['php']), 3, '0');
    $meta = array_merge($meta, ['managed' => true, 'baseline' => RELEASE, 'profile' => $id, 'repository' => $repo,
        'branch' => $branch, 'source' => $source, 'phpVersion' => (int) $major * 10000 + (int) $minor * 100 + (int) $patch]);
    $warnings = moduleRequirementErrors($minimums, $profile['xoops'], $profile['php']);
    $files = generatedFiles($meta, $profile);
    $meta['libraries'] = $id === '25x' ? [] : usedLibraries($root);
    // The pages in the main folder include header.php, too.
    $pages = glob($root . '/*.php');
    $pages = array_diff(array_map(basename(...), $pages === false ? [] : $pages), ['xoops_version.php', 'phpstan-bootstrap.php', 'rector.php']);
    $files['phpstan.neon.dist'] = str_replace("              - include/*\n", "              - include/*\n" . implode('', array_map(static fn(string $page): string => "              - $page\n", $pages)), $files['phpstan.neon.dist']);
    $matches = glob($root . '/tests/*Test.php');
    foreach ($matches === false ? [] : $matches as $test) {
        if (1 === preg_match('/^[\w.-]+$/D', basename($test))) {
            $files['phpunit.xml.dist'] = str_replace('<directory>tests/Unit</directory>', '<directory>tests/Unit</directory>' . "\n            <file>tests/" . basename($test) . '</file>', $files['phpunit.xml.dist']);
        }
    }
    $scrutinizer = is_file($root . '/.scrutinizer.yml') ? textFile($root . '/.scrutinizer.yml') : '';
    $ours = isset($prior['files']['.scrutinizer.yml']);
    $replace = ! $ours && $scrutinizer !== '' && isOldScrutinizer($scrutinizer);
    if ($ours || $replace || $scrutinizer === '') {
        $files['.scrutinizer.yml'] = scrutinizerFile($root, $id, $major . '.' . $minor, $scrutinizer, $name);
    }
    if ($replace) {
        $warnings[] = "Removed the old settings in .scrutinizer.yml, the new ones fit the branch $id";
    }
    $conflicts = $changes = [];
    $meta['files'] = [];
    $meta['composer'] = [];
    $defaults = composerDefaults($meta, $profile);
    // Keep compatible constraints chosen by the module without reporting drift.
    if (($composer['require']['php'] ?? '') === '^' . $profile['php']) {
        $defaults['require']['php'] = $composer['require']['php'];
    }
    // From PHP 8.4 on the set-up tells when a module keeps an older PHPUnit than ours.
    if ($meta['phpVersion'] >= 80300 && $meta['phpVersion'] < 80400 && ($composer['require-dev']['phpunit/phpunit'] ?? '') === '^12.0') {
        $defaults['require-dev']['phpunit/phpunit'] = '^12.0';
    }
    mergeComposer($composer, $defaults, $prior['composer'] ?? [], $meta['composer'], $warnings);
    if ($original !== $composer) {
        if (is_file($root . '/composer.lock') && $original !== []) {
            $warnings[] = 'Refresh the existing Composer lock before merging';
        }
        $changes['composer.json'] = encodeJson($composer);
    }
    foreach (['phpstan-baseline.neon', 'phpstan-tests-baseline.neon'] as $baseline) {
        if (! is_file($root . '/' . $baseline)) {
            $changes[$baseline] = textFile(BASE . '/phpstan-baseline.neon');
        }
    }
    foreach (['.gitignore', '.gitattributes'] as $file) {
        $old = is_file($root . '/' . $file) ? textFile($root . '/' . $file) : '';
        $begin = "# BEGIN xoops-devops\n";
        $end = "# END xoops-devops\n";
        if (($first = strpos($old, $begin)) !== false) {
            $last = strpos($old, $end, $first);
            if ($last === false || substr_count($old, $begin) !== 1) {
                throw new RuntimeException("Malformed $file block");
            }
            $length = $last + strlen($end) - $first;
            $block = substr($old, $first, $length);
            if (hash('sha256', $block) !== ($prior['files'][$file] ?? null)) {
                $conflicts[] = $file;
            }
        } else {
            $first = strlen($old);
            $length = 0;
        }
        $block = $begin . rtrim(textFile(BASE . ($file === '.gitattributes' ? '/common/module.gitattributes' : '/.gitignore'))) . "\n" . $end;
        $meta['files'][$file] = hash('sha256', $block);
        $around = substr($old, 0, $first) . substr($old, $first + $length);
        if (trim($around) !== '' && hasOnlyOldLines($around, $file, $block)) {
            $new = $block;
            $warnings[] = "Removed old standard lines from $file, the common ones take their place";
        } else {
            $new = substr_replace($old, ($first > 0 && $old[$first - 1] !== "\n" ? "\n" : '') . $block, $first, $length);
        }
        if ($old !== $new) {
            $changes[$file] = $new;
        }
    }
    foreach ($files as $path => $body) {
        $old = is_file($root . '/' . $path) ? textFile($root . '/' . $path) : null;
        if ($old !== $body) {
            if ($old !== null && hash('sha256', $old) !== ($prior['files'][$path] ?? null) && (! $replace || $path !== '.scrutinizer.yml')) {
                $conflicts[] = $path;
            }
            $changes[$path] = $body;
        }
        $meta['files'][$path] = hash('sha256', $body);
    }
    foreach (cleanUp($root, $version) as $path => [$body, $reason]) {
        $changes[$path] = $body;
        $warnings[] = $reason;
    }
    $private = privateFiles($root);
    if ($private !== []) {
        $warnings[] = 'Git contains files of private folders (00, 01 or 02), for example ' . $private[0] . '. To take them out and keep them on your disk: git rm -r --cached and the name of the folder';
    }
    $json = encodeJson($meta);
    if (! is_file($manifest) || textFile($manifest) !== $json) {
        $changes['.xoops-devops.json'] = $json;
    }
    foreach (array_keys($changes) as $path) {
        for ($part = $root . '/' . $path; $part !== $root; $part = dirname($part)) {
            if (is_link($part) || (file_exists($part) && str_replace('\\', '/', (string) realpath($part)) !== $part)) {
                throw new RuntimeException("Refusing linked target $part");
            }
        }
    }

    return [$id, $warnings, $conflicts, $changes];
}

/** A file for the first engine of Scrutinizer, or one that reads a XOOPS from a repository that has moved. */
function isOldScrutinizer(string $text): bool
{
    return preg_match('~github\.com/(?:XOOPS/XoopsCore|XoopsX/legacy)~i', $text) === 1 || preg_match('/^build:/m', $text) !== 1;
}

/**
 * The settings for Scrutinizer: it reads the XOOPS of this branch, but checks only the module.
 *
 * @param string $old the file that the module has now: other modules that it reads stay
 */
function scrutinizerFile(string $root, string $id, string $php, string $old, string $module): string
{
    $modules = [];
    preg_match_all('~git clone\b([^\n]*?)https://github\.com/([\w.-]+/([\w.-]+?))(?:\.git)?(?:\s|$)~', $old, $found, PREG_SET_ORDER);
    foreach ($found as [, $options, $repository, $name]) {
        // Nearly every old file reads the module Tag, only few modules use it.
        if (preg_match('~^(?:xoops|XoopsCore\w*|legacy|tag)$~i', $name) !== 1) {
            $modules[$name] = (preg_match('~(?:-b|--branch)[ =]([\w./-]+)~', $options, $branch) === 1 ? '--branch ' . $branch[1] . ' ' : '') . 'https://github.com/' . $repository;
        }
    }
    foreach (moduleCode($root) as $code) {
        if (preg_match('~XoopsModules\\\\+Tag\b|modules/tag/~', $code) === 1) {
            $modules['tag'] = 'https://github.com/XoopsModules/tag';

            break;
        }
    }
    // A module does not have to read itself.
    unset($modules[$module]);
    ksort($modules);
    $steps = $id === '40x'
        ? ['mkdir xoops-core', 'cp stubs/xoops.stub xoops-core/xoops.php']
        : ['git clone --depth=1 --branch ' . $id[0] . '.' . $id[1] . '.x https://github.com/XOOPS/xoops xoops-core'];
    $paths = ['xoops-core/*'];
    foreach ($modules as $name => $repository) {
        $steps[] = 'git clone --depth=1 ' . $repository . ' ' . $name;
        $paths[] = $name . '/*';
    }
    if (in_array($id, ['28x', '40x'], true)) {
        // These branches get XMF from Composer, in 2.5 and 2.7 it is part of the repository.
        $steps[] = 'composer update --no-interaction --no-progress --no-scripts --no-plugins';
        $paths[] = 'vendor/*';
    }

    return str_replace(
        ['PROFILE', 'IMAGE', 'PHP_VERSION', "          - STEPS\n", "    - PATHS\n"],
        // PHP 7.4 and 8.0 do not go with the OpenSSL 3 of the newer image.
        [$id, version_compare($php, '8.1', '<') ? 'default-bionic' : 'default-jammy', $php, '          - ' . implode("\n          - ", $steps) . "\n", '    - ' . implode("\n    - ", $paths) . "\n"],
        textFile(BASE . '/common/scrutinizer.yml')
    );
}

/** Rules that came with old templates and that nobody wrote for this module. */
function hasOnlyOldLines(string $text, string $file, string $block): bool
{
    $lines = static fn(string $text): array => array_filter(array_map(
        static fn(string $line): string => (string) preg_replace('/\s+/', ' ', trim($line)),
        explode("\n", $text)
    ), static fn(string $line): bool => $line !== '');

    return array_diff($lines($text), $lines(textFile(BASE . '/config/old-lines' . $file . '.txt')), $lines($block)) === [];
}

/**
 * Files that every module has, and files that none needs any more.
 *
 * @return array<string,array{?string,string}> path, new text (null: remove the file) and what to tell
 */
function cleanUp(string $root, string $version): array
{
    $files = [];
    if (is_file($root . '/.codeclimate.yml')) {
        $files['.codeclimate.yml'] = [null, 'Removed .codeclimate.yml, XOOPS does not use Code Climate any more'];
    }
    // Only when it does nothing but read a file that is not there on GitHub
    $own = is_file($root . '/phpstan.neon') ? trim((string) preg_replace('/^\s*#.*$/m', '', textFile($root . '/phpstan.neon'))) : '';
    if (preg_match('~^includes:\s+-\s*[\'"]?(?:\.\./)+phpstan\.neon(?:\.dist)?[\'"]?$~D', $own) === 1) {
        $files['phpstan.neon'] = [null, 'Removed phpstan.neon, it only pointed to a file outside of the module'];
    }
    $readme = is_file($root . '/README.md') ? textFile($root . '/README.md') : '';
    // The picture often comes from shields.io, then only the link leads to Code Climate.
    $new = preg_replace('~\[!\[[^\]]*\]\((?:[^)]*codeclimate[^)]*\)\]\([^)]*|[^)]*\)\]\([^)]*codeclimate\.com[^)]*)\)[ \t]*\n?~i', '', $readme) ?? $readme;
    if ($new !== $readme) {
        $files['README.md'] = [$new, 'Removed the badge of Code Climate from README.md'];
    }
    $names = scandir($root);
    if (preg_grep('/^(?:licen[sc]e|copying)(?:\.|$)/i', $names === false ? [] : $names) === []
        && preg_match('~[\'"]license[\'"]\s*(?:\]\s*=|=>)\s*[\'"]([^\'"]*)~i', $version, $license) === 1
        && preg_match('~(?<![al])GPL|GNU General Public~i', $license[1]) === 1 && ! str_contains($license[1], '3')) {
        $files['LICENSE'] = [textFile(BASE . '/LICENSE'), 'Added LICENSE, the text of the GPL 2 that xoops_version.php names'];
    }

    return $files;
}

/** @return list<string> files that Git tracks although they are in a private folder. Deeper down, 01 and 02 can be folders of the module. */
function privateFiles(string $root): array
{
    // The module can also be a folder inside of a larger checkout.
    for ($top = $root; ! file_exists($top . '/.git'); $top = dirname($top)) {
        if (dirname($top) === $top) {
            return [];
        }
    }
    $found = preg_grep('~(?:^|/)00/|^0[12]/~', explode("\0", runCommand(['git', 'ls-files', '-z'], $root)));

    return $found === false ? [] : array_values($found);
}

/**
 * @param array<string,?string> $changes
 */
function applyPlan(string $root, array $changes): void
{
    if ($changes === []) {
        return;
    }
    $backup = sys_get_temp_dir() . '/xoops-backup-' . bin2hex(random_bytes(8));
    foreach ($changes as $path => $body) {
        if (is_file($root . '/' . $path)) {
            if (! is_dir(dirname($backup . '/' . $path))) {
                mkdir(dirname($backup . '/' . $path), 0700, true);
            }
            if (! copy($root . '/' . $path, $backup . '/' . $path)) {
                throw new RuntimeException("Backup failed: $path");
            }
        }
    }
    if (is_dir($backup)) {
        fwrite(STDERR, "Backups: $backup\n");
    }
    $written = [];

    try {
        foreach ($changes as $path => $body) {
            $file = $root . '/' . $path;
            $written[] = $path;
            if ($body === null) {
                if (! unlink($file)) {
                    throw new RuntimeException("Cannot remove $path");
                }

                continue;
            }
            if (! is_dir(dirname($file))) {
                mkdir(dirname($file), 0755, true);
            }
            if (file_put_contents($file, $body, LOCK_EX) !== strlen($body)) {
                throw new RuntimeException("Write failed: $path");
            }
        }
    } catch (Throwable $e) {
        // All files or none: half of them would look like your own changes the next time.
        foreach ($written as $path) {
            if (is_file($backup . '/' . $path)) {
                copy($backup . '/' . $path, $root . '/' . $path);
            } elseif (is_file($root . '/' . $path)) {
                unlink($root . '/' . $path);
            }
        }

        throw $e;
    }
}

/**
 * @param array<string,string> $options
 */
function processModule(string $dir, string $branch, string $repo, array $options): int
{
    $real = realpath($dir);
    if ($real === false) {
        throw new RuntimeException('Missing module');
    }
    $root = str_replace('\\', '/', $real);
    [$id, $warnings, $conflicts, $changes] = plan($root, $branch, $repo, $options['profile'] ?? null);
    $write = isset($options['apply']) || isset($options['pr']);
    $status = $conflicts !== [] ? 'conflict' : ($changes !== [] ? ($write ? 'applied' : 'pending') : 'current');
    if ($write && $conflicts === []) {
        applyPlan($root, $changes);
    }
    echo json_encode(['repo' => $repo, 'branch' => $branch, 'id' => $id, 'status' => $status,
        'warnings' => $warnings, 'conflicts' => $conflicts, 'files' => array_keys($changes)], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), "\n";
    if ($conflicts !== []) {
        return 2;
    }
    if (isset($options['pr']) && $changes !== []) {
        proposeChanges($root, $branch, $repo, array_keys($changes), $warnings);
    }

    return isset($options['verify']) && ($changes !== [] || $warnings !== []) ? 1 : 0;
}

function main(): int
{
    $raw = getopt('', ['module:', 'branch:', 'repo:', 'profile:', 'apply', 'verify', 'dry-run', 'pilots', 'org:', 'pr', 'all'], $index);
    $args = [];
    foreach ($raw as $key => $value) {
        if (is_array($value)) {
            throw new InvalidArgumentException("Repeated option --$key");
        }
        $args[$key] = (string) $value;
    }
    if (isset($GLOBALS['argv'][$index]) || count(array_intersect(['apply', 'verify', 'dry-run', 'pr'], array_keys($args))) > 1) {
        throw new InvalidArgumentException('Invalid options or conflicting write modes');
    }
    if (isset($args['module'])) {
        if (isset($args['pr']) || isset($args['org']) || isset($args['pilots']) || isset($args['all'])) {
            throw new InvalidArgumentException('Use --apply for local changes only');
        }
        $dir = realpath($args['module']);
        if ($dir === false) {
            throw new RuntimeException('No module directory');
        }
        $repo = $args['repo'] ?? basename($dir);
        $branch = $args['branch'] ?? runCommand(['git', 'branch', '--show-current'], $dir);

        return processModule($dir, $branch, $repo, $args);
    }
    if (isset($args['apply']) || ! isset($args['org']) || $args['org'] !== 'XoopsModules') {
        throw new InvalidArgumentException('Specify --module=PATH [--branch=25x] [--apply|--verify] or --org=XoopsModules --pilots [--pr]');
    }
    require_once __DIR__ . '/fleet.php';

    return fleet($args);
}

if (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 1) === []) {
    try {
        exit(main());
    } catch (Throwable $e) {
        fwrite(STDERR, $e->getMessage() . "\n");
        exit(2);
    }
}
