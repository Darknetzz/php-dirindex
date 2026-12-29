#!/usr/bin/env php
<?php
/**
 * Install local git hooks:
 *   - git pushdev alias → push, then rolling dev release when on `dev`
 *     (not named "push": git ignores aliases that hide built-in commands)
 *   - core.hooksPath → scripts/githooks (post-merge / post-checkout rebuild index.min.php)
 *
 * Usage:
 *   php scripts/install-hooks.php
 *   php scripts/install-hooks.php --status
 *   php scripts/install-hooks.php --uninstall
 *   php scripts/install-hooks.php --force   # overwrite a non-ours alias.pushdev / core.hooksPath
 *
 * Hooks are not cloned with the repo — run this once after each fresh clone.
 */

declare(strict_types=1);

require __DIR__ . '/common.php';

// Path-independent: survives repo moves / different mount paths.
const PUSH_ALIAS = '!f() { php "$(git rev-parse --show-toplevel)/scripts/git-push.php" "$@"; }; f';
const HOOKS_PATH = 'scripts/githooks';

$action = 'install';
$force = false;
foreach (array_slice($argv, 1) as $arg) {
    switch ($arg) {
        case '--status':
            $action = 'status';
            break;
        case '--uninstall':
            $action = 'uninstall';
            break;
        case '--force':
            $force = true;
            break;
        case '-h':
        case '--help':
            out('Usage: php scripts/install-hooks.php [--status|--uninstall|--force]');
            exit(0);
        default:
            fail("Unknown argument: {$arg}");
    }
}

function localConfig(string $key): string
{
    return output(['git', 'config', '--local', '--get', $key]);
}

/** True for the current alias and for older installs of the same wrapper (shell version, absolute path). */
function isOurAlias(string $value): bool
{
    return str_contains($value, '/scripts/git-push.php') || str_contains($value, '/scripts/git-push.sh');
}

/** Older installs set alias.push, which git never runs. */
function removeLegacyAlias(): void
{
    if (isOurAlias(localConfig('alias.push'))) {
        must(['git', 'config', '--local', '--unset', 'alias.push']);
        out('Removed the old alias.push (git never ran it).');
    }
}

$alias = localConfig('alias.pushdev');
$hooks = localConfig('core.hooksPath');

if ($action === 'status') {
    $code = 0;
    if (isOurAlias(localConfig('alias.push'))) {
        out('Old alias.push found, git never runs it (re-run php scripts/install-hooks.php to remove it)');
        $code = 1;
    }
    if ($alias === PUSH_ALIAS) {
        out('Dev release alias (git pushdev): installed');
    } else {
        out('Dev release alias (git pushdev): ' . match (true) {
            isOurAlias($alias) => 'stale (re-run php scripts/install-hooks.php to refresh)',
            $alias !== '' => 'not installed (alias.pushdev is customized)',
            default => 'not installed',
        });
        if ($alias !== '') {
            out("  alias.pushdev = {$alias}");
        }
        $code = 1;
    }
    if ($hooks === HOOKS_PATH) {
        out('Min rebuild hooks (post-merge/post-checkout): installed');
    } else {
        out('Min rebuild hooks: not installed' . ($hooks !== '' ? " (core.hooksPath is customized)\n  core.hooksPath = {$hooks}" : ''));
        $code = 1;
    }
    exit($code);
}

if ($action === 'uninstall') {
    removeLegacyAlias();
    if (isOurAlias($alias)) {
        must(['git', 'config', '--local', '--unset', 'alias.pushdev']);
        out('Removed git pushdev alias for rolling dev releases.');
    } else {
        out('Nothing to remove for pushdev alias.');
    }
    if ($hooks === HOOKS_PATH) {
        must(['git', 'config', '--local', '--unset', 'core.hooksPath']);
        out('Removed core.hooksPath (min rebuild hooks).');
    } else {
        out('Nothing to remove for core.hooksPath.');
    }
    exit(0);
}

if ($alias !== '' && $alias !== PUSH_ALIAS && isOurAlias($alias)) {
    out('Refreshing stale pushdev alias (old path or format).');
    $alias = '';
}
foreach (['alias.pushdev' => [$alias, PUSH_ALIAS], 'core.hooksPath' => [$hooks, HOOKS_PATH]] as $key => [$current, $wanted]) {
    if ($current === '' || $current === $wanted) {
        continue;
    }
    if (!$force) {
        fail("{$key} is already set to something else:\n  {$current}\nUnset it first, or re-run with --force.");
    }
    out("Overwriting customized {$key} (--force).");
}

if (PHP_OS_FAMILY !== 'Windows') {
    foreach (glob(HOOKS_PATH . '/*') as $hook) {
        chmod($hook, fileperms($hook) & 0777 | 0111);
    }
}

removeLegacyAlias();
must(['git', 'config', '--local', 'alias.pushdev', PUSH_ALIAS]);
must(['git', 'config', '--local', 'core.hooksPath', HOOKS_PATH]);

out(<<<'TXT'
Installed:
  • git pushdev pushes, then runs scripts/dev-release.php when on branch dev
  • git pull / branch checkout rebuilds index.min.php when sources change
Requires gh auth for dev releases. Plain git push only pushes.
Skip a min rebuild once by setting SKIP_MIN_BUILD=1.

Note: git does not clone hooks. Re-run php scripts/install-hooks.php after each fresh clone.
TXT);
