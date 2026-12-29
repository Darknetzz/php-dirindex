#!/usr/bin/env php
<?php
/**
 * Local CI checks (replacement for .github/workflows/ci.yml).
 *
 * Usage:
 *   php scripts/ci.php
 */

declare(strict_types=1);

require __DIR__ . '/common.php';

out('==> Building index.min.php');
must(script('build-min.php'));

out('==> Syntax check');
foreach (['index.php', 'index.min.php', ...glob('scripts/*.php')] as $file) {
    must([PHP_BINARY, '-l', $file]);
}

out('==> Verifying index.min.php is up to date');
must(script('build-min.php', '--check'));

out('CI checks passed.');
