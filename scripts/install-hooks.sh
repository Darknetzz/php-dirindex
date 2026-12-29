#!/usr/bin/env bash
# Install local git hooks:
#   - git pushdev alias → push, then rolling dev release when on `dev`
#     (not named "push": git ignores aliases that hide built-in commands)
#   - core.hooksPath → scripts/githooks (post-merge / post-checkout rebuild index.min.php)
#
# Usage (from repo root):
#   ./scripts/install-hooks.sh
#   ./scripts/install-hooks.sh --status
#   ./scripts/install-hooks.sh --uninstall
#   ./scripts/install-hooks.sh --force   # overwrite a non-ours alias.pushdev / core.hooksPath
#
# Hooks are not cloned with the repo — run this once after each fresh clone.

set -euo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
cd "$ROOT"

# Path-independent: survives repo moves / different mount paths.
PUSH_ALIAS='!f() { "$(git rev-parse --show-toplevel)/scripts/git-push.sh" "$@"; }; f'
HOOKS_PATH="scripts/githooks"
ACTION="install"
FORCE=0

for arg in "$@"; do
    case "$arg" in
        --status)
            ACTION="status"
            ;;
        --uninstall)
            ACTION="uninstall"
            ;;
        --force)
            FORCE=1
            ;;
        -h|--help)
            echo "Usage: ./scripts/install-hooks.sh [--status|--uninstall|--force]"
            exit 0
            ;;
        *)
            echo "Unknown argument: $arg" >&2
            exit 1
            ;;
    esac
done

current_alias() {
    git config --local --get alias.pushdev 2>/dev/null || true
}

# Older installs set alias.push, which git never runs.
legacy_alias() {
    git config --local --get alias.push 2>/dev/null || true
}

remove_legacy_alias() {
    if is_ours_push_alias "$(legacy_alias)"; then
        git config --local --unset alias.push
        echo "Removed the old alias.push (git never ran it)."
    fi
}

current_hooks_path() {
    git config --local --get core.hooksPath 2>/dev/null || true
}

# True for the current alias or older absolute-path installs of the same wrapper.
is_ours_push_alias() {
    local value="$1"
    [[ -z "$value" ]] && return 1
    [[ "$value" == "$PUSH_ALIAS" ]] && return 0
    # Legacy: !bash "/abs/path/.../scripts/git-push.sh"
    [[ "$value" == *'/scripts/git-push.sh'* || "$value" == *'/scripts/git-push.sh"' ]] && return 0
    return 1
}

push_ok() {
    [[ "$(current_alias)" == "$PUSH_ALIAS" ]]
}

hooks_ok() {
    [[ "$(current_hooks_path)" == "$HOOKS_PATH" ]]
}

ensure_hook_scripts_executable() {
    chmod +x "$ROOT/scripts/git-push.sh" "$ROOT/scripts/dev-release.sh" \
        "$ROOT/scripts/rebuild-min-if-needed.sh" \
        "$ROOT/scripts/githooks/post-merge" \
        "$ROOT/scripts/githooks/post-checkout"
}

case "$ACTION" in
    status)
        ok=0
        if is_ours_push_alias "$(legacy_alias)"; then
            echo "Old alias.push found, git never runs it (re-run ./scripts/install-hooks.sh to remove it)"
            ok=1
        fi
        if push_ok; then
            echo "Dev release alias (git pushdev): installed"
        else
            alias_value="$(current_alias)"
            if is_ours_push_alias "$alias_value"; then
                echo "Dev release alias (git pushdev): stale (re-run ./scripts/install-hooks.sh to refresh)"
                echo "  alias.pushdev = $alias_value"
            elif [[ -n "$alias_value" ]]; then
                echo "Dev release alias (git pushdev): not installed (alias.pushdev is customized)"
                echo "  alias.pushdev = $alias_value"
            else
                echo "Dev release alias (git pushdev): not installed"
            fi
            ok=1
        fi
        if hooks_ok; then
            echo "Min rebuild hooks (post-merge/post-checkout): installed"
        else
            hooks_value="$(current_hooks_path)"
            if [[ -n "$hooks_value" ]]; then
                echo "Min rebuild hooks: not installed (core.hooksPath is customized)"
                echo "  core.hooksPath = $hooks_value"
            else
                echo "Min rebuild hooks: not installed"
            fi
            ok=1
        fi
        exit "$ok"
        ;;
    uninstall)
        remove_legacy_alias
        alias_value="$(current_alias)"
        if is_ours_push_alias "$alias_value"; then
            git config --local --unset alias.pushdev
            echo "Removed git pushdev alias for rolling dev releases."
        else
            echo "Nothing to remove for pushdev alias."
        fi
        hooks_value="$(current_hooks_path)"
        if [[ "$hooks_value" == "$HOOKS_PATH" ]]; then
            git config --local --unset core.hooksPath
            echo "Removed core.hooksPath (min rebuild hooks)."
        else
            echo "Nothing to remove for core.hooksPath."
        fi
        ;;
    install)
        ensure_hook_scripts_executable

        existing="$(current_alias)"
        if [[ -n "$existing" && "$existing" != "$PUSH_ALIAS" ]]; then
            if is_ours_push_alias "$existing"; then
                echo "Refreshing stale pushdev alias (old path or format)."
            elif [[ "$FORCE" -eq 1 ]]; then
                echo "Overwriting customized alias.pushdev (--force)."
            else
                echo "alias.pushdev is already set to something else:" >&2
                echo "  $existing" >&2
                echo "Unset it first, or re-run with --force." >&2
                exit 1
            fi
        fi

        existing_hooks="$(current_hooks_path)"
        if [[ -n "$existing_hooks" && "$existing_hooks" != "$HOOKS_PATH" ]]; then
            if [[ "$FORCE" -eq 1 ]]; then
                echo "Overwriting customized core.hooksPath (--force)."
            else
                echo "core.hooksPath is already set to something else:" >&2
                echo "  $existing_hooks" >&2
                echo "Unset it first, or re-run with --force." >&2
                exit 1
            fi
        fi

        remove_legacy_alias
        git config --local alias.pushdev "$PUSH_ALIAS"
        git config --local core.hooksPath "$HOOKS_PATH"

        echo "Installed:"
        echo "  • git pushdev pushes, then runs scripts/dev-release.sh when on branch dev"
        echo "  • git pull / branch checkout rebuilds index.min.php when sources change"
        echo "Requires gh auth for dev releases. Plain git push only pushes."
        echo "Skip min rebuild once: SKIP_MIN_BUILD=1 git pull …"
        echo
        echo "Note: git does not clone hooks. Re-run ./scripts/install-hooks.sh after each fresh clone."
        ;;
esac
