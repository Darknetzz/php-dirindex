#!/usr/bin/env php
<?php
/**
 * Publish or refresh the rolling dev GitHub prerelease locally.
 * Normally run by `git pushdev` (scripts/git-push.php) and scripts/release.php
 * (install the alias with scripts/install-hooks.php).
 *
 * Usage:
 *   php scripts/dev-release.php
 *   php scripts/dev-release.php --dry-run
 */

declare(strict_types=1);

require __DIR__ . '/common.php';

const DEV_TAG = 'dev-rolling';
const INDEX_BACKUP = ROOT . '/index.php.bak.dev-release';
const DIST = 'dist-dev';
const NOTES_FILE = 'dev-release-notes.md';

$dryRun = false;
foreach (array_slice($argv, 1) as $arg) {
    switch ($arg) {
        case '--dry-run':
            $dryRun = true;
            break;
        case '-h':
        case '--help':
            out('Usage: php scripts/dev-release.php [--dry-run]');
            exit(0);
        default:
            fail("Unknown argument: {$arg}");
    }
}

function restoreIndexPhp(): void
{
    if (is_file(INDEX_BACKUP)) {
        if (!rename(INDEX_BACKUP, INDEX)) {
            err('Could not restore index.php: move index.php.bak.dev-release back by hand.');
            return;
        }
        capture(script('build-min.php'));
    }
}

$branch = output(['git', 'branch', '--show-current']);
if ($branch !== DEFAULT_BRANCH) {
    err('Warning: not on ' . DEFAULT_BRANCH . " (on '{$branch}'). Continuing with current HEAD.");
}

requireGh();

$sha = output(['git', 'rev-parse', 'HEAD']);
$shortSha = output(['git', 'rev-parse', '--short=7', 'HEAD']);
if ($sha === '' || $shortSha === '') {
    fail('Could not read the current git commit.');
}

if ($dryRun) {
    out("==> Embedding build ref {$shortSha} in index.php (temporary, not committed)");
    out("dry-run: would set \$dirindexBuildRef = '{$shortSha}'");
    out('==> Building minified artifact');
    out('dry-run: php scripts/build-min.php');
    out('==> Syntax check');
    out('dry-run: php -l index.php');
    out('dry-run: php -l index.min.php');
    out('==> Packaging release files');
    out('dry-run: package ' . DIST . '/');
    out('==> Generating dev release notes');
    out("dry-run: GITHUB_SHA={$sha} scripts/dev-release-notes.php > " . NOTES_FILE);
    out('==> Moving ' . DEV_TAG . " to {$shortSha} (GitHub first, then origin)");
    out("dry-run: check {$shortSha} is on origin, wait for it on GitHub, move " . DEV_TAG . ' there and on origin');
    out('==> Publishing GitHub prerelease ' . DEV_TAG);
    out('dry-run: gh release create/upload ' . DEV_TAG . ' with ' . DIST . '/index.php and index.min.php');
    out('Dry run complete.');
    exit(0);
}

// A run stopped during the build leaves its backup behind, and the build ref in index.php.
if (is_file(INDEX_BACKUP)) {
    $withoutRef = static fn(string $path): ?string =>
        preg_replace('/^\$dirindexBuildRef = \'[^\']*\';/m', '', readFileOrFail($path));
    if ($withoutRef(INDEX) !== $withoutRef(INDEX_BACKUP)) {
        fail('index.php.bak.dev-release is left from a stopped run, but index.php has changed since. Make sure $dirindexBuildRef is empty in index.php, delete the backup, then rerun.');
    }
    out('==> Restoring index.php from a run that was stopped');
    restoreIndexPhp();
}

out("==> Embedding build ref {$shortSha} in index.php (temporary, not committed)");
$source = readFileOrFail(INDEX);
$embedded = preg_replace('/^\$dirindexBuildRef = \'[^\']*\';/m', "\$dirindexBuildRef = '{$shortSha}';", $source, -1, $count);
if ($embedded === null || $count === 0) {
    fail('Could not embed the build ref: $dirindexBuildRef line not found in index.php.');
}
if (!copy(INDEX, INDEX_BACKUP)) {
    fail('Could not back up index.php.');
}
register_shutdown_function('restoreIndexPhp');
writeFileOrFail(INDEX, $embedded);

out('==> Building minified artifact');
must(script('build-min.php'));

out('==> Syntax check');
must([PHP_BINARY, '-l', 'index.php']);
must([PHP_BINARY, '-l', 'index.min.php']);

out('==> Packaging release files');
packageFiles(DIST, ['index.php', 'index.min.php', 'README.md', 'CHANGELOG.md']);

out('==> Generating dev release notes');
putenv("GITHUB_SHA={$sha}");
if (capture(script('dev-release-notes.php'), $notes) !== 0) {
    fail('Could not generate the dev release notes.');
}
writeFileOrFail(NOTES_FILE, $notes);

// Everything below uses the packaged copies. Restore now, so stopping the script
// during the wait for the mirror cannot leave the build ref in index.php.
restoreIndexPhp();

out('==> Moving ' . DEV_TAG . " to {$shortSha} (GitHub first, then origin)");
must(['git', 'fetch', '-q', 'origin']);
if (output(['git', 'branch', '-r', '--contains', $sha]) === '') {
    fail("{$shortSha} is not on origin yet: push it first.");
}
waitForGithub(substr($sha, 0, 7), "commits/{$sha}");
moveGithubTag(DEV_TAG, $sha);
if (!ok(['git', 'tag', '-f', DEV_TAG, $sha])) {
    fail('Could not move the local ' . DEV_TAG . ' tag.');
}
must(['git', 'push', '-q', '--force', 'origin', 'refs/tags/' . DEV_TAG]);

out('==> Publishing GitHub prerelease ' . DEV_TAG);
publishGithubRelease(
    DEV_TAG,
    'Development (rolling)',
    NOTES_FILE,
    [DIST . '/index.php', DIST . '/index.min.php'],
    ['--prerelease']
);

out("\nDev release published:\n  https://github.com/" . GITHUB_REPO . '/releases/tag/' . DEV_TAG . "\n\nBuild ref: {$shortSha}");
