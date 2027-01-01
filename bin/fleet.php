<?php

declare(strict_types=1);

/**
 * @param list<string> $paths
 * @param list<string> $warnings
 */
function proposeChanges(string $root, string $branch, string $repo, array $paths, array $warnings): void
{
    $ref = readJson($root . '/.xoops-devops.json')['workflowRef'];
    runCommand(['gh', 'api', "repos/XoopsModules/module-devops/contents/.github/workflows/module-ci.yml?ref=$ref", '--jq', '.sha'], $root);
    $head = "devops/$branch-" . RELEASE;
    $target = "XoopsModules/$repo";
    $existing = runCommand(['gh', 'pr', 'list', '-R', $target, '--head', $head, '--base', $branch, '--json', 'url'], $root);
    if (json_decode($existing, true, 512, JSON_THROW_ON_ERROR) !== []) {
        fwrite(STDERR, "Review the existing $target PR for $head before replacing it.\n");

        return;
    }
    // Never execute scripts from a checkout with the fleet write token.
    runCommand(['git', 'switch', '-c', $head], $root);
    // Git refuses a removed file that it did not know.
    $tracked = explode("\0", runCommand(['git', 'ls-files', '-z', '--', ...$paths], $root));
    $paths = array_values(array_filter($paths, static fn(string $path): bool => is_file($root . '/' . $path) || in_array($path, $tracked, true)));
    runCommand(['git', 'add', '-f', '--', ...$paths], $root);
    $title = 'Refresh XOOPS DevOps ' . RELEASE . " for $branch";
    runCommand(['git', '-c', 'user.name=XOOPS DevOps', '-c', 'user.email=41898282+github-actions[bot]@users.noreply.github.com', 'commit', '-m', $title], $root);
    runCommand(['git', 'push', 'origin', "HEAD:refs/heads/$head"], $root);
    $url = runCommand(['gh', 'pr', 'create', '-R', $target, '--base', $branch, '--head', $head, '--title', $title,
        '--body', "Review generated files and CI results before merging.\n" . implode("\n", $warnings)], $root);
    fwrite(STDERR, "$url\n");
}

/**
 * @param array<string,string> $options
 */
function fleet(array $options): int
{
    if (count(array_intersect(['repo', 'pilots', 'all'], array_keys($options))) !== 1 || isset($options['profile'])) {
        throw new InvalidArgumentException('Select --pilots, --repo=NAME or --all. Use the overrides file for profile exceptions.');
    }
    /** @var list<string> $branches */
    $branches = array_keys(readJson(BASE . '/config/branches.json'));
    $skip = readJson(BASE . '/config/exclusions.json');
    /** @var array<string,list<string>> $targets */
    $targets = [];
    if (isset($options['pilots'])) {
        $targets = readJson(BASE . '/config/pilots.json');
    } elseif (isset($options['repo'])) {
        $targets[$options['repo']] = $branches;
    } else {
        $names = runCommand(['gh', 'api', '--paginate', 'orgs/XoopsModules/repos?per_page=100', '--jq',
            '.[] | select(.archived == false and .disabled == false and .fork == false) | .name'], __DIR__);
        foreach (explode("\n", str_replace("\r", '', $names)) as $repo) {
            $targets[$repo] = $branches;
        }
    }
    $base = sys_get_temp_dir() . '/xoops-review-' . bin2hex(random_bytes(6));
    mkdir($base, 0700);
    $status = $seen = 0;
    /** @var list<string> $wanted */
    foreach ($targets as $repo => $wanted) {
        if (1 !== preg_match('/^[a-zA-Z0-9_][\w.-]*$/D', (string) $repo) || in_array($repo, $skip, true)) {
            continue;
        }

        try {
            $url = "https://github.com/XoopsModules/$repo.git";
            $heads = runCommand(['git', 'ls-remote', '--heads', $url, ...$wanted], $base);
            foreach ($wanted as $branch) {
                if ((isset($options['branch']) && $branch !== $options['branch']) || 1 !== preg_match('~refs/heads/' . preg_quote($branch, '~') . '\r?$~m', $heads)) {
                    continue;
                }
                $dir = "$base/$repo-$branch";
                runCommand(['git', 'clone', '-q', '--depth=1', '--single-branch', '--branch', $branch, $url, $dir], $base);
                if (! is_file("$dir/xoops_version.php") || (isset($options['all'], $options['pr']) && ! is_file("$dir/.xoops-devops.json"))) {
                    continue;
                }
                ++$seen;
                $status = max($status, processModule($dir, $branch, (string) $repo, $options));
            }
        } catch (Throwable $e) {
            fwrite(STDERR, "$repo: " . $e->getMessage() . "\n");
            $status = 2;
        }
    }
    fwrite(STDERR, "Checked $seen branches. Copies in $base\n");

    return $seen > 0 ? $status : 2;
}
