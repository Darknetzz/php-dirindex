#!/usr/bin/env php
<?php
/**
 * Create a version tag, push it to origin (GitLab mirrors it to GitHub), move main to it,
 * and publish release assets via gh CLI.
 *
 * Usage:
 *   php scripts/release.php                  # prompt; default bumps last version segment
 *   php scripts/release.php v1.0.0
 *   php scripts/release.php v1.0.0 "Optional short annotated-tag message (GitHub release body uses CHANGELOG)"
 *   php scripts/release.php --dry-run
 */

declare(strict_types=1);

require __DIR__ . '/common.php';

const DIST = 'dist';
const NOTES_FILE = 'release-notes.md';
const USAGE = <<<'TXT'
Usage: php scripts/release.php [tag] [message] [--dry-run]

  tag       Version tag in vMAJOR.MINOR.PATCH form (e.g. v1.0.0). Prompted when omitted;
            default is the latest tag with the patch segment bumped by 1.
  message   Optional annotated-tag message (defaults to this version's CHANGELOG section)
  --dry-run Show what would happen without editing CHANGELOG, committing, tagging, or pushing

Examples:
  php scripts/release.php
  php scripts/release.php v1.0.0
  php scripts/release.php v1.2.0 "Fix upload overwrite prompt"
TXT;
const EMPTY_UNRELEASED = "## [Unreleased]\n\n### Added\n\n### Changed\n\n### Fixed\n\n\n";

function promptForTag(): string
{
    $latest = strtok(output(['git', 'tag', '-l', 'v[0-9]*.[0-9]*.[0-9]*', '--sort=-v:refname']), "\r\n") ?: '';
    $default = preg_match('/^v(\d+)\.(\d+)\.(\d+)$/', $latest, $m)
        ? "v{$m[1]}.{$m[2]}." . ((int) $m[3] + 1)
        : 'v0.1.0';

    out($latest !== '' ? "Latest tag: {$latest}" : 'No existing v* tags found.');
    fwrite(STDOUT, "Release tag [{$default}]: ");
    $line = fgets(STDIN);
    if ($line === false) {
        fail("\nNo tag given.");
    }
    return trim($line) ?: $default;
}

/** Today's date in the system time zone. PHP itself defaults to UTC, so ask git. */
function localDate(): string
{
    if (preg_match('/ (\d+) ([+-])(\d\d)(\d\d)$/', output(['git', 'var', 'GIT_COMMITTER_IDENT']), $m)) {
        $offset = ((int) $m[3] * 60 + (int) $m[4]) * 60;
        return gmdate('Y-m-d', (int) $m[1] + ($m[2] === '-' ? -$offset : $offset));
    }
    return date('Y-m-d');
}

function finalizeChangelog(string $version, bool $dryRun): void
{
    $text = readFileOrFail(CHANGELOG);
    if (!preg_match('/^## \[Unreleased\]/m', $text)) {
        fail('CHANGELOG.md must contain a ## [Unreleased] section');
    }
    if (!preg_match('/^- /m', changelogSection('Unreleased', false))) {
        fail('CHANGELOG.md [Unreleased] has no bullet entries. Add notes before releasing.');
    }

    $heading = "## [{$version}] - " . localDate();
    if ($dryRun) {
        out("dry-run: would rename ## [Unreleased] to {$heading}");
        out('dry-run: would prepend a fresh ## [Unreleased] section');
        return;
    }
    writeFileOrFail(CHANGELOG, preg_replace('/^## \[Unreleased\][^\n]*/m', EMPTY_UNRELEASED . $heading, $text, 1));
}

function updateIndexVersion(string $version, bool $dryRun): void
{
    $text = preg_replace('/^(\$dirindexVersion = \')[^\']*\';/m', "\${1}{$version}';", readFileOrFail(INDEX), -1, $count);
    if ($text === null || $count === 0) {
        fail('index.php must define $dirindexVersion for release tagging');
    }
    if ($dryRun) {
        out("dry-run: would set \$dirindexVersion to {$version} in index.php");
        return;
    }
    writeFileOrFail(INDEX, $text);
}

/** Restore www-data read access for PHP-FPM deployments (best effort, not on Windows). */
function ensureWebServerReadable(bool $dryRun, string ...$files): void
{
    foreach (array_filter($files, 'is_file') as $file) {
        if ($dryRun) {
            out("dry-run: would ensure web-server read access on {$file}");
        } elseif (PHP_OS_FAMILY !== 'Windows') {
            @chmod($file, fileperms($file) & 0777 | 0044);
            if (ok(['getent', 'passwd', 'www-data'])) {
                ok(['setfacl', '-m', 'u:www-data:r', $file]);
            }
        }
    }
}

function createZip(string $zipFile, string $dir): void
{
    if (!class_exists('ZipArchive')) {
        $zipFile = realpath(ROOT) . "/{$zipFile}";
        chdir($dir);
        must(['zip', '-r', $zipFile, '.']);
        chdir(ROOT);
        return;
    }
    $zip = new ZipArchive();
    if ($zip->open($zipFile, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        fail("Could not create {$zipFile}");
    }
    foreach (array_diff(scandir($dir), ['.', '..']) as $name) {
        $zip->addFile("{$dir}/{$name}", $name);
    }
    if (!$zip->close()) {
        fail("Could not write {$zipFile}");
    }
}

$dryRun = false;
$args = [];
foreach (array_slice($argv, 1) as $arg) {
    if ($arg === '--dry-run') {
        $dryRun = true;
    } elseif ($arg === '-h' || $arg === '--help') {
        out(USAGE);
        exit(0);
    } else {
        $args[] = $arg;
    }
}
if (count($args) > 2) {
    fail("Unexpected argument: {$args[2]}\n" . USAGE);
}

$tag = ($args[0] ?? '') ?: promptForTag();
$message = $args[1] ?? '';
if (!preg_match('/^v\d+\.\d+\.\d+$/D', $tag)) {
    fail("Tag must match vMAJOR.MINOR.PATCH (e.g. v1.0.0). Got: {$tag}");
}
$version = substr($tag, 1);

$branch = output(['git', 'branch', '--show-current']);
if ($branch !== DEFAULT_BRANCH) {
    fail('Not on ' . DEFAULT_BRANCH . " (on '{$branch}'). Checkout " . DEFAULT_BRANCH . ' before releasing.');
}

if (capture(['git', 'status', '--porcelain'], $status) !== 0) {
    fail('Could not read git status.');
}
$dirty = preg_grep('/^(.. CHANGELOG\.md)?$/D', explode("\n", $status), PREG_GREP_INVERT);
if ($dirty) {
    fail("Working tree is not clean. Commit or stash changes before releasing.\n" . implode("\n", $dirty));
}

if (ok(['git', 'rev-parse', $tag])) {
    fail("Tag already exists locally: {$tag}");
}
foreach (['origin' => 'origin', 'GitHub' => 'git@github.com:' . GITHUB_REPO . '.git'] as $label => $remote) {
    if (ok(['git', 'ls-remote', '--exit-code', '--tags', $remote, "refs/tags/{$tag}"])) {
        fail("Tag already exists on {$label}: {$tag}");
    }
}

// main only ever moves forward to the released commit, so everything on it must be in this branch.
must(['git', 'fetch', '-q', 'origin']);
$stableRef = 'origin/' . STABLE_BRANCH;
if (ok(['git', 'rev-parse', '-q', '--verify', $stableRef]) && !ok(['git', 'merge-base', '--is-ancestor', $stableRef, 'HEAD'])) {
    fail(STABLE_BRANCH . ' has commits that are not in ' . DEFAULT_BRANCH . ". Run: git merge {$stableRef}");
}

if (!$dryRun && !class_exists('ZipArchive') && !ok(['zip', '-v'])) {
    fail("The PHP zip extension or the zip command is needed to package the release.");
}

$step = static function (array $cmd) use ($dryRun): void {
    $dryRun ? out('dry-run: ' . commandText($cmd)) : must($cmd);
};

out('==> Finalizing CHANGELOG.md');
finalizeChangelog($version, $dryRun);

out('==> Updating index.php version');
updateIndexVersion($version, $dryRun);

ensureWebServerReadable($dryRun, 'CHANGELOG.md', 'index.php');

if ($message === '') {
    if ($dryRun) {
        out("dry-run: annotated tag message and GitHub release body would use the CHANGELOG section for {$tag}");
        $message = "(CHANGELOG section for {$tag})";
    } else {
        $message = rtrim(changelogSection($version, true), "\n");
        if ($message === '') {
            fail("No CHANGELOG section found for {$tag} after finalizing CHANGELOG.md");
        }
    }
}

if (!$dryRun && !ok(['git', 'diff', '--quiet', 'CHANGELOG.md', 'index.php'])) {
    must(['git', 'add', 'CHANGELOG.md', 'index.php']);
    must(['git', 'commit', '-m', "Prepare release {$tag}"]);
}

out('==> Verifying minified build');
$step(script('build-min.php'));
ensureWebServerReadable($dryRun, 'index.min.php');
$step([PHP_BINARY, '-l', 'index.php']);
$step([PHP_BINARY, '-l', 'index.min.php']);

$ahead = output(['git', 'rev-list', '--count', 'origin/' . DEFAULT_BRANCH . '..HEAD'], '0');
if ($ahead !== '0') {
    out('==> Pushing ' . DEFAULT_BRANCH . " (ahead of origin: {$ahead})");
    $step(['git', 'push', 'origin', DEFAULT_BRANCH]);
}

out("==> Creating annotated tag {$tag}");
$step(['git', 'tag', '-a', $tag, '-m', $message]);

out('==> Pushing tag to origin (the GitLab push mirror copies it to GitHub)');
$step(['git', 'push', 'origin', $tag]);

out('==> Moving ' . STABLE_BRANCH . " to {$tag}");
$moveStable = ['git', 'push', 'origin', "{$tag}^{commit}:refs/heads/" . STABLE_BRANCH];
if ($dryRun) {
    $step($moveStable);
} elseif (run($moveStable) !== 0) {
    // The tag is already public, so finish the release.
    err('Warning: could not move ' . STABLE_BRANCH . " ({$tag} is not affected). Retry: git push origin \"{$tag}^{commit}:refs/heads/" . STABLE_BRANCH . '"');
}

out('==> Packaging release assets');
$zipName = "php-dirindex-{$tag}.zip";
if ($dryRun) {
    out('dry-run: package ' . DIST . "/ and {$zipName}");
    out("dry-run: scripts/changelog-section.php {$tag} > " . NOTES_FILE);
    out("dry-run: gh release create {$tag} with assets");
    out('dry-run: scripts/dev-release.php (refresh the rolling dev release)');
    out('Dry run complete. No tag was created.');
    exit(0);
}

requireGh();
waitForGithub($tag, "git/ref/tags/{$tag}");

packageFiles(DIST, ['index.php', 'index.min.php', 'README.md', 'CHANGELOG.md']);
createZip($zipName, DIST);

$notes = changelogSection($version, true);
if ($notes === '') {
    fail("No CHANGELOG section for {$tag}");
}
writeFileOrFail(NOTES_FILE, $notes);

publishGithubRelease($tag, $tag, NOTES_FILE, [DIST . '/index.php', DIST . '/index.min.php', $zipName]);

// Otherwise the Dev channel keeps serving a build from before this release.
out('==> Refreshing the rolling dev release');
if (run(script('dev-release.php')) !== 0) {
    err("Warning: dev release publish failed ({$tag} itself is published). Rerun php scripts/dev-release.php.");
}

out("\nRelease {$tag} published:\n  https://github.com/" . GITHUB_REPO . "/releases/tag/{$tag}");
