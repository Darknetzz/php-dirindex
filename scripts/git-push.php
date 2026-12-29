#!/usr/bin/env php
<?php
/**
 * Wrapper around git push: after a successful push on dev, publish the rolling
 * dev GitHub prerelease locally (no GitHub Actions).
 *
 * Installed as the local `git pushdev` alias by scripts/install-hooks.php
 * (git ignores aliases named after built-in commands such as push).
 * Bypass: plain git push …  or set SKIP_DEV_RELEASE=1
 */

declare(strict_types=1);

require __DIR__ . '/common.php';

$args = array_slice($argv, 1);
$status = run(['git', 'push', ...$args]);
if ($status !== 0) {
    exit($status > 0 ? $status : 1);
}

if ((string) getenv('SKIP_DEV_RELEASE') !== ''
    || array_intersect(['--dry-run', '-n'], $args)
    || output(['git', 'branch', '--show-current']) !== DEFAULT_BRANCH) {
    exit(0);
}

out('==> Publishing rolling dev release (scripts/dev-release.php)');
if (run(script('dev-release.php')) !== 0) {
    err('Warning: dev release publish failed (git push succeeded).');
}
