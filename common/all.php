<?php

declare(strict_types=1);

// "composer check": all checks of GitHub on your own computer, in plain words.
if (PHP_SAPI !== 'cli') {
    exit;
}
$root = dirname(__DIR__);
putenv('COMPOSER_PROCESS_TIMEOUT=0');
$binary = getenv('COMPOSER_BINARY');
$composer = is_string($binary) && $binary !== '' ? escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($binary) : 'composer';
// name, Composer command, exit code that only means "there are suggestions", what to do then
$steps = [
    ['PHP syntax', 'lint', 0, ''],
    ['Version and requirements', 'check:module', 0, ''],
    ['composer.json', 'validate --strict', 0, ''],
    ['Unit tests', 'test:unit', 0, ''],
    ['Mistakes in the code', 'analyse', 0, ''],
    ['Mistakes in the tests', 'analyse:tests', 0, ''],
    ['Known problems in libraries', 'audit', 0, ''],
    ['Formatting', 'cs:check', 8, 'composer fix does it for you'],
    ['Newer ways to write PHP', 'rector', 2, 'composer rector shows them'],
];
$logs = $root . '/.build/check';
if (! is_dir($logs)) {
    mkdir($logs, 0777, true);
}
echo "\n";
$failed = [];
foreach ($steps as $step) {
    list($name, $command, $suggestions, $hint) = $step;
    echo str_pad('  ' . $name . ' ', 34, '.') . ' ';
    $output = [];
    $code = 0;
    exec('cd ' . escapeshellarg($root) . ' && ' . $composer . ' ' . $command . ' --no-interaction --no-ansi 2>&1', $output, $code);
    file_put_contents($logs . '/' . str_replace(':', '-', explode(' ', $command)[0]) . '.txt', implode("\n", $output) . "\n");
    if ($code === 0) {
        echo "OK\n";
    } elseif ($suggestions !== 0 && $code === $suggestions) {
        echo 'suggestions (' . $hint . ")\n";
    } else {
        echo "PLEASE FIX\n";
        $failed[$name] = $output;
    }
}
foreach ($failed as $name => $output) {
    // progress bars and Composer's own lines say nothing about the module
    $lines = preg_grep('/^\s*$|\[[=>-]+\]|^(?:> |Script )|^Note: Using config/', $output, PREG_GREP_INVERT);
    $lines = is_array($lines) ? array_values($lines) : [];
    echo "\n--- " . $name . " ---\n" . implode("\n", array_slice($lines, 0, 30)) . "\n";
    if (count($lines) > 30) {
        echo '... ' . (count($lines) - 30) . " more lines\n";
    }
}
echo $failed === []
    ? "\nEverything is fine. GitHub will accept it.\n"
    : "\nPlease fix: " . implode(', ', array_keys($failed)) . ".\nThe complete texts are in .build/check\n";
exit($failed === [] ? 0 : 1);
