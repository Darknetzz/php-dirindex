#!/usr/bin/env php
<?php
/**
 * Generate release notes for the rolling dev GitHub release.
 *
 * Usage:
 *   php scripts/dev-release-notes.php > dev-release-notes.md
 *
 * Uses GITHUB_SHA when set; otherwise uses git HEAD. Reads version/build ref from index.php.
 */

declare(strict_types=1);

require __DIR__ . '/common.php';

$source = readFileOrFail(INDEX);
$value = static fn(string $name): string =>
    preg_match('/^\$' . $name . " = '([^']*)'/m", $source, $m) ? $m[1] : '';

$version = $value('dirindexVersion');
$sha = getenv('GITHUB_SHA') ?: output(['git', 'rev-parse', 'HEAD'], 'unknown');
$ref = $value('dirindexBuildRef') ?: substr($sha, 0, 7);
$date = gmdate('Y-m-d');

// Read by the update check, so stable installs are not offered the code they already have.
$sameAs = output(['git', 'rev-parse', '-q', '--verify', "refs/tags/v{$version}^{commit}"]) === $sha
    ? "\n**Same as:** v{$version}"
    : '';

echo <<<MD
Rolling development build from the `dev` branch.

**Build:** {$ref}
**Version:** {$version}
**Commit:** {$sha}
**Date:** {$date}{$sameAs}

Install via **About → Channel: Dev → Check for updates**, or download `index.php` / `index.min.php` below.


MD;

if (is_file(CHANGELOG)) {
    echo "### Unreleased changes\n\n", changelogSection('Unreleased', false);
}
