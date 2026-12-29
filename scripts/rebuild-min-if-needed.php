#!/usr/bin/env php
<?php
/**
 * Rebuild index.min.php when index.php or scripts/build-min.php changed
 * between two commits (or always on a fresh checkout / missing min file).
 *
 * Usage:
 *   php scripts/rebuild-min-if-needed.php <oldrev> <newrev>
 * Bypass: SKIP_MIN_BUILD=1
 */

declare(strict_types=1);

require __DIR__ . '/common.php';

if ((string) getenv('SKIP_MIN_BUILD') !== '') {
    exit(0);
}
if ($argc < 3) {
    fail('Usage: php scripts/rebuild-min-if-needed.php <oldrev> <newrev>');
}

[, $old, $new] = $argv;

// An empty or all-zero old revision means a fresh clone.
if (is_file('index.min.php') && trim($old, '0') !== '') {
    $changed = explode("\n", output(['git', 'diff-tree', '-r', '--name-only', '--no-commit-id', $old, $new]));
    if (!array_intersect(['index.php', 'scripts/build-min.php'], $changed)) {
        exit(0);
    }
}

out('==> Rebuilding index.min.php (scripts/build-min.php)');
if (run(script('build-min.php')) !== 0) {
    err('Warning: index.min.php rebuild failed (git operation succeeded).');
}
