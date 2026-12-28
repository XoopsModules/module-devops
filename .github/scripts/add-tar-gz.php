<?php

declare(strict_types=1);

/**
 * Adds a tar.gz to the module releases that have only a ZIP.
 *
 * Runs in one place for the whole organization, see .github/workflows/release-tar-gz.yml.
 * The tar.gz is made from the published ZIP, so both have the same files, and it is compared
 * with the ZIP before it is uploaded. A tar.gz that exists already is never replaced.
 *
 *   php .github/scripts/add-tar-gz.php                    all repositories
 *   php .github/scripts/add-tar-gz.php --repo=extcal      one repository
 *   php .github/scripts/add-tar-gz.php --dry-run          makes and compares, uploads nothing
 *   php .github/scripts/add-tar-gz.php --zip=file.zip     converts a local file, no GitHub
 *
 * Needs PHP 8.2 with zip and zlib, the GitHub CLI (gh) with GH_TOKEN, and tar.
 */

const ORGANIZATION = 'XoopsModules';

/** Releases from this day on get a tar.gz. Of the older ones only the latest release of a module. */
const SINCE = '2026-12-28T00:00:00Z';

const RELEASES_QUERY = <<<'GRAPHQL'
    query($owner: String!, $endCursor: String) {
      organization(login: $owner) {
        repositories(first: 25, after: $endCursor, privacy: PUBLIC) {
          pageInfo { hasNextPage endCursor }
          nodes {
            name
            isArchived
            releases(first: 30, orderBy: {field: CREATED_AT, direction: DESC}) {
              nodes { tagName isDraft publishedAt releaseAssets(first: 100) { nodes { name } } }
            }
          }
        }
      }
    }
    GRAPHQL;

/**
 * Runs a program without a shell, so that a tag or a file name can never become a command.
 *
 * @param list<string> $command
 */
function run(array $command): string
{
    $process = proc_open($command, [1 => ['pipe', 'w'], 2 => STDERR], $pipes);
    if (!is_resource($process)) {
        throw new RuntimeException("cannot start {$command[0]}");
    }
    $output = (string) stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    if (proc_close($process) !== 0) {
        throw new RuntimeException('failed: ' . implode(' ', array_slice($command, 0, 4)));
    }

    return $output;
}

/**
 * @return list<array{name: string, isArchived: bool, releases: array{nodes: list<array<string, mixed>>}}>
 */
function repositories(): array
{
    $all    = [];
    $cursor = null;
    do {
        $command = ['gh', 'api', 'graphql', '-f', 'query=' . RELEASES_QUERY, '-f', 'owner=' . ORGANIZATION];
        if ($cursor !== null) {
            array_push($command, '-f', "endCursor=$cursor");
        }
        $answer = json_decode(run($command), true, 512, JSON_THROW_ON_ERROR);
        $page   = $answer['data']['organization']['repositories'];
        array_push($all, ...$page['nodes']);
        $cursor = $page['pageInfo']['endCursor'];
    } while ($page['pageInfo']['hasNextPage']);

    return $all;
}

/**
 * The ZIP files without a tar.gz beside them: of every release since SINCE, and of the latest
 * release that has a ZIP at all.
 *
 * @param list<array<string, mixed>> $releases
 * @return list<array{tag: string, zip: string, assets: list<string>}>
 */
function missing(array $releases): array
{
    $releases = array_filter($releases, static fn (array $release): bool => !$release['isDraft']);
    usort($releases, static fn (array $a, array $b): int => $b['publishedAt'] <=> $a['publishedAt']);

    $missing = [];
    $latest  = true;
    foreach ($releases as $release) {
        $assets = array_column($release['releaseAssets']['nodes'], 'name');
        $zips   = array_filter($assets, static fn (string $name): bool => str_ends_with(strtolower($name), '.zip'));
        if ($zips === []) {
            continue;
        }
        if ($latest || $release['publishedAt'] >= SINCE) {
            foreach ($zips as $zip) {
                if (!in_array(tarName($zip), $assets, true)) {
                    $missing[] = ['tag' => $release['tagName'], 'zip' => $zip, 'assets' => $assets];
                }
            }
        }
        $latest = false;
    }

    return $missing;
}

function tarName(string $zipName): string
{
    return substr($zipName, 0, -4) . '.tar.gz';
}

/** The header of one entry in a tar archive (POSIX ustar): owner root, readable for everybody. */
function tarHeader(string $name, int $size, int $time): string
{
    $isFolder = str_ends_with($name, '/');
    $prefix   = '';
    $short    = $name;
    if (strlen($name) > 100) {
        // The format has 100 bytes for the end of a path and 155 for its beginning.
        $slash = strpos($name, '/', strlen($name) - 101);
        if ($slash === false || $slash > 155 || $slash === strlen($name) - 1) {
            throw new UnexpectedValueException("path too long for a tar archive: $name");
        }
        $prefix = substr($name, 0, $slash);
        $short  = substr($name, $slash + 1);
    }
    $header = pack(
        'a100a8a8a8a12a12a8a1a100a6a2a32a32a8a8a155a12',
        $short,
        $isFolder ? '0000755' : '0000644',
        '0000000',
        '0000000',
        sprintf('%011o', $size),
        sprintf('%011o', $time),
        '        ',
        $isFolder ? '5' : '0',
        '',
        'ustar',
        '00',
        'root',
        'root',
        '0000000',
        '0000000',
        $prefix,
        ''
    );
    $checksum = array_sum((array) unpack('C*', $header));

    return substr_replace($header, sprintf("%06o\0 ", $checksum), 148, 8);
}

function openZip(string $path): ZipArchive
{
    $zip = new ZipArchive();
    if ($zip->open($path, ZipArchive::RDONLY) !== true) {
        throw new UnexpectedValueException('cannot open the ZIP');
    }

    return $zip;
}

/**
 * The entries of a ZIP. Refuses names that would leave the folder where the archive is unpacked.
 *
 * @return array<string, array{index: int, time: int}>
 */
function entries(ZipArchive $zip): array
{
    $entries = [];
    for ($index = 0; $index < $zip->numFiles; $index++) {
        $stat = $zip->statIndex($index, ZipArchive::FL_ENC_RAW);
        if ($stat === false) {
            throw new UnexpectedValueException("cannot read entry $index");
        }
        $name = $stat['name'];
        if (preg_match('~^/|[\\\\:\x00-\x1F]|(^|/)\.\.?(/|$)|//~', $name) || isset($entries[$name])) {
            throw new UnexpectedValueException('unusable name in the ZIP: ' . json_encode($name));
        }
        $zip->getExternalAttributesIndex($index, $system, $attributes);
        if ($system === ZipArchive::OPSYS_UNIX && (($attributes >> 16) & 0170000) === 0120000) {
            throw new UnexpectedValueException("the ZIP has a symbolic link: $name");
        }
        $entries[$name] = ['index' => $index, 'time' => max(0, (int) $stat['mtime'])];
    }
    if ($entries === []) {
        throw new UnexpectedValueException('the ZIP is empty');
    }
    foreach (array_keys($entries) as $name) {
        for ($parent = dirname((string) $name); $parent !== '.'; $parent = dirname($parent)) {
            if (isset($entries[$parent])) {
                throw new UnexpectedValueException("the ZIP has a file and a folder with the same name: $parent");
            }
        }
    }

    return $entries;
}

function writeTarGz(string $zipPath, string $tarPath): void
{
    $zip = openZip($zipPath);
    $tar = gzopen($tarPath, 'wb9') ?: throw new RuntimeException("cannot create $tarPath");
    $put = static function (string $data) use ($tar, $tarPath): void {
        if (gzwrite($tar, $data) !== strlen($data)) {
            throw new RuntimeException("cannot write $tarPath");
        }
    };
    foreach (entries($zip) as $name => $entry) {
        $name    = (string) $name;
        $content = str_ends_with($name, '/') ? '' : $zip->getFromIndex($entry['index']);
        if ($content === false) {
            throw new UnexpectedValueException("cannot read $name");
        }
        $put(tarHeader($name, strlen($content), $entry['time']));
        if ($content !== '') {
            $put($content . str_repeat("\0", (512 - strlen($content) % 512) % 512));
        }
    }
    $put(str_repeat("\0", 1024));
    gzclose($tar);
    $zip->close();
}

/** Unpacks the tar.gz with the tar program and compares every file with the ZIP. */
function compare(string $zipPath, string $tarPath, string $folder): int
{
    mkdir($folder);
    run(['tar', '-xzf', $tarPath, '-C', $folder]);

    $zip      = openZip($zipPath);
    $expected = [];
    foreach (entries($zip) as $name => $entry) {
        $name = (string) $name;
        if (str_ends_with($name, '/')) {
            is_dir("$folder/$name") || throw new UnexpectedValueException("the tar.gz lacks the folder $name");
            continue;
        }
        if (!is_file("$folder/$name") || file_get_contents("$folder/$name") !== $zip->getFromIndex($entry['index'])) {
            throw new UnexpectedValueException("not the same in the tar.gz: $name");
        }
        $expected[$name] = true;
    }
    $zip->close();

    $found = 0;
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($folder, FilesystemIterator::SKIP_DOTS));
    foreach ($files as $file) {
        $found += $file->isFile() ? 1 : 0;
    }
    if ($found !== count($expected)) {
        throw new UnexpectedValueException("$found files in the tar.gz, " . count($expected) . ' in the ZIP');
    }

    return $found;
}

function workFolder(): string
{
    $folder = sys_get_temp_dir() . '/tar-gz-' . bin2hex(random_bytes(6));
    mkdir($folder);

    return $folder;
}

function removeFolder(string $folder): void
{
    $items = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($folder, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($items as $item) {
        $item->isDir() && !$item->isLink() ? rmdir($item->getPathname()) : unlink($item->getPathname());
    }
    rmdir($folder);
}

/** Keeps a text from a release on one line, so that it cannot give a command to the workflow. */
function oneLine(string $text): string
{
    return (string) preg_replace('/[\x00-\x1F]+/', ' ', $text);
}

/** @param array{tag: string, zip: string, assets: list<string>} $item */
function addTarGz(string $repository, array $item, bool $dryRun, string $folder): string
{
    $from = ORGANIZATION . "/$repository";
    $zip  = "$folder/release.zip";
    run(['gh', 'release', 'download', '-R', $from, '-p', $item['zip'], '-O', $zip, '--', $item['tag']]);

    $tar = $folder . '/' . basename(tarName($item['zip']));
    writeTarGz($zip, $tar);
    $files = compare($zip, $tar, "$folder/unpacked");
    if (in_array($item['zip'] . '.sha256', $item['assets'], true)) {
        file_put_contents("$tar.sha256", hash_file('sha256', $tar) . '  ' . basename($tar) . "\n");
        // First the checksum: if the second upload fails, the next run finds the tar.gz missing and does both again.
        $dryRun || run(['gh', 'release', 'upload', '--clobber', '-R', $from, '--', $item['tag'], "$tar.sha256"]);
    }
    $dryRun || run(['gh', 'release', 'upload', '-R', $from, '--', $item['tag'], $tar]);

    return "$files files, " . round(filesize($tar) / 1024) . ' KB' . ($dryRun ? ', not uploaded (dry run)' : '');
}

$options = getopt('', ['repo:', 'dry-run', 'zip:']);
if (isset($options['zip'])) {
    $tar = tarName((string) $options['zip']);
    writeTarGz((string) $options['zip'], $tar);
    echo compare((string) $options['zip'], $tar, workFolder() . '/unpacked'), " files, the same in both: $tar\n";
    exit(0);
}

$only    = (string) ($options['repo'] ?? '');
$summary = [];
$failed  = false;
$known   = false;
foreach (repositories() as $repository) {
    if ($repository['isArchived'] || ($only !== '' && strcasecmp($repository['name'], $only) !== 0)) {
        continue;
    }
    $known = true;
    foreach (missing($repository['releases']['nodes']) as $item) {
        $title = oneLine("{$repository['name']} {$item['tag']}: {$item['zip']}");
        $folder = workFolder();
        try {
            $result = addTarGz($repository['name'], $item, isset($options['dry-run']), $folder);
        } catch (UnexpectedValueException $exception) {
            // The ZIP itself cannot be converted. That stays so, it must not fail every run.
            $result = 'SKIPPED, ' . oneLine($exception->getMessage());
            echo "::warning::$title: $result\n";
        } catch (RuntimeException $exception) {
            $failed = true;
            $result = 'FAILED, ' . oneLine($exception->getMessage());
            echo "::error::$title: $result\n";
        } finally {
            removeFolder($folder);
        }
        echo "$title: $result\n";
        $summary[] = "- $title: $result";
    }
}
if (!$known) {
    echo "::error::No such repository, or it is archived\n";
    exit(1);
}
$text = $summary === [] ? 'Every release that needs a tar.gz has one.' : implode("\n", $summary);
echo $summary === [] ? "$text\n" : '';
if (is_string(getenv('GITHUB_STEP_SUMMARY')) && getenv('GITHUB_STEP_SUMMARY') !== '') {
    file_put_contents((string) getenv('GITHUB_STEP_SUMMARY'), "$text\n", FILE_APPEND);
}
exit($failed ? 1 : 0);
