<?php
/**
 * Shared helpers for the scripts in this folder. Not meant to be run on its own.
 */

declare(strict_types=1);

// The repo may be cloned into a web root: never run these scripts over HTTP.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

const ROOT = __DIR__ . '/..';
const CHANGELOG = ROOT . '/CHANGELOG.md';
const INDEX = ROOT . '/index.php';
const DEFAULT_BRANCH = 'dev';
const STABLE_BRANCH = 'main';

// GitHub is a read-only push mirror of the GitLab origin; there is no github remote.
define('GITHUB_REPO', getenv('GITHUB_REPO') ?: 'Darknetzz/php-dirindex');

chdir(ROOT);

function out(string $line = ''): void
{
    fwrite(STDOUT, $line . "\n");
}

function err(string $line): void
{
    fwrite(STDERR, $line . "\n");
}

function fail(string $line, int $code = 1): never
{
    err($line);
    exit($code);
}

/**
 * Run a command with inherited input/output and return its exit code.
 * STDOUT is not passed explicitly: PHP then rewinds it, which garbles output redirected to a file.
 */
function run(array $cmd): int
{
    $proc = @proc_open($cmd, [], $pipes);
    return is_resource($proc) ? proc_close($proc) : 127;
}

/** Run a command and stop the script when it fails. */
function must(array $cmd): void
{
    $code = run($cmd);
    if ($code !== 0) {
        fail("Command failed (exit {$code}): " . commandText($cmd), $code > 0 ? $code : 1);
    }
}

/** Run a command silently and return its exit code; stdout goes to $output. */
function capture(array $cmd, ?string &$output = null): int
{
    $output = '';
    $proc = @proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['null']], $pipes);
    if (!is_resource($proc)) {
        return 127;
    }
    $output = (string) stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    return proc_close($proc);
}

/** Stdout of a command without trailing newlines, or $default when it fails. */
function output(array $cmd, string $default = ''): string
{
    return capture($cmd, $text) === 0 ? rtrim($text, "\r\n") : $default;
}

function ok(array $cmd): bool
{
    return capture($cmd) === 0;
}

function commandText(array $cmd): string
{
    return implode(' ', array_map(static fn(string $arg): string => $arg === PHP_BINARY ? 'php' : $arg, $cmd));
}

/** Command line for another script in this folder. */
function script(string $name, string ...$args): array
{
    return [PHP_BINARY, "scripts/{$name}", ...$args];
}

function readFileOrFail(string $path): string
{
    $text = is_file($path) ? file_get_contents($path) : false;
    return $text === false ? fail('Missing ' . basename($path)) : $text;
}

function writeFileOrFail(string $path, string $text): void
{
    if (file_put_contents($path, $text) !== strlen($text)) {
        fail("Could not write {$path}");
    }
}

/** Create an empty folder and copy the given repo files into it. */
function packageFiles(string $dir, array $files): void
{
    if (!is_dir($dir) && !mkdir($dir)) {
        fail("Could not create {$dir}");
    }
    foreach (array_diff(scandir($dir), ['.', '..']) as $name) {
        if (!unlink("{$dir}/{$name}")) {
            fail("Could not remove {$dir}/{$name}");
        }
    }
    foreach ($files as $file) {
        if (!copy(ROOT . "/{$file}", "{$dir}/{$file}")) {
            fail("Could not copy {$file} to {$dir}");
        }
    }
}

/** Lines under a "## [name]" changelog heading, up to the next one. */
function changelogSection(string $name, bool $withHeading): string
{
    $section = '';
    $found = false;
    foreach (preg_split('/(?<=\n)/', readFileOrFail(CHANGELOG)) as $line) {
        if (!$found) {
            $found = str_starts_with($line, "## [{$name}]");
            if ($found && $withHeading) {
                $section .= $line;
            }
        } elseif (str_starts_with($line, '## [')) {
            break;
        } else {
            $section .= $line;
        }
    }
    return $section;
}

function requireGh(): void
{
    if (!ok(['gh', '--version'])) {
        fail("The gh CLI is required to publish GitHub releases.\nInstall: https://cli.github.com/");
    }
    if (!ok(['gh', 'auth', 'status'])) {
        fail('gh is not authenticated. Run: gh auth login');
    }
}

/** Wait until the GitLab push mirror has copied something to GitHub (gh release needs it there). */
function waitForGithub(string $label, string $apiPath, int $timeout = 600): void
{
    $deadline = time() + $timeout;
    out("==> Waiting for the GitLab push mirror to copy {$label} to GitHub");
    while (!ok(['gh', 'api', 'repos/' . GITHUB_REPO . "/{$apiPath}"])) {
        if (time() >= $deadline) {
            fail("{$label} is not on GitHub yet: check the push mirror (GitLab > Settings > Repository > Mirroring repositories), then rerun.");
        }
        sleep(10);
    }
}

/**
 * Point a (lightweight) tag on GitHub at a commit, creating or moving it.
 * Rolling tags move on GitHub first, then on origin, so the mirror (which keeps
 * divergent refs) finds both sides equal and has nothing to sync.
 */
function moveGithubTag(string $tag, string $sha): void
{
    $repo = 'repos/' . GITHUB_REPO;
    $cmd = ok(['gh', 'api', "{$repo}/git/ref/tags/{$tag}"])
        ? ['gh', 'api', '--silent', '-X', 'PATCH', "{$repo}/git/refs/tags/{$tag}", '-f', "sha={$sha}", '-F', 'force=true']
        : ['gh', 'api', '--silent', '-X', 'POST', "{$repo}/git/refs", '-f', "ref=refs/tags/{$tag}", '-f', "sha={$sha}"];
    must($cmd);
}

/** Create a GitHub release, or update the text and files of an existing one. */
function publishGithubRelease(string $tag, string $title, string $notesFile, array $assets, array $flags = []): void
{
    $repo = ['--repo', GITHUB_REPO];
    $details = [...$flags, '--title', $title, '--notes-file', $notesFile];
    if (ok(['gh', 'release', 'view', $tag, ...$repo])) {
        must(['gh', 'release', 'upload', $tag, ...$repo, ...$assets, '--clobber']);
        must(['gh', 'release', 'edit', $tag, ...$repo, ...$details]);
    } else {
        must(['gh', 'release', 'create', $tag, ...$repo, ...$details, ...$assets]);
    }
}
