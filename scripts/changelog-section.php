#!/usr/bin/env php
<?php
/**
 * Print the CHANGELOG.md section for a release version (header through next version).
 *
 * Usage:
 *   php scripts/changelog-section.php 1.0.0
 *   php scripts/changelog-section.php v1.0.0
 */

declare(strict_types=1);

require __DIR__ . '/common.php';

$version = $argv[1] ?? '';
if ($version === '') {
    fail("Usage: php scripts/changelog-section.php VERSION\n  VERSION may be v1.0.0 or 1.0.0");
}

echo changelogSection(preg_replace('/^v/', '', $version), true);
