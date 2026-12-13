#!/bin/bash
# Keep the installed copy in the hosting user's home, outside public_html.
set -euo pipefail
export LC_ALL=C GIT_TERMINAL_PROMPT=0
unset SSH_ASKPASS GIT_ASKPASS

fail() {
    printf 'adminka deploy: %s\n' "$*" >&2
    exit 1
}

if [[ $# != 2 || ( $1 != --check && $1 != --ssh ) || $2 != /* ]]; then
    fail "Usage: /bin/bash $0 --check|--ssh /absolute/path/to/adminka_production"
fi
mode=$1
expected=''
if [[ $mode == --ssh ]]; then
    # Never evaluate command text supplied by an SSH client.
    [[ ${SSH_ORIGINAL_COMMAND:-} =~ ^(check|deploy)\ ([0-9a-f]{40})$ ]] || fail 'Expected check or deploy and the full commit SHA.'
    mode=--${BASH_REMATCH[1]}
    expected=${BASH_REMATCH[2]}
fi
cd -- "$2" || fail 'Cannot open the application directory.'
[[ $(git rev-parse --show-toplevel) == "$(pwd -P)" ]] || fail 'Expected the root of the server checkout.'
[[ $(git symbolic-ref --quiet HEAD) == refs/heads/master ]] || fail 'Expected the master branch.'

origin=$(git config --get remote.origin.url) || fail 'No origin configured.'
case "${origin%.git}" in
    https://github.com/myroff/adminka_production|git@github.com:myroff/adminka_production|ssh://git@github.com/myroff/adminka_production) ;;
    *) fail 'Unexpected origin. Check the URL for myroff/adminka_production.' ;;
esac

# Manual checks and automated deployments share a kernel-managed lock.
exec 9>"$HOME/.adminka-deploy.lock"
flock -w 120 9 || fail 'Another deployment is running.'

if [[ -z ${GIT_SSH_COMMAND:-} ]] && ! git config --get core.sshCommand >/dev/null; then
    export GIT_SSH_COMMAND='ssh -o BatchMode=yes -o StrictHostKeyChecking=yes -o ConnectTimeout=15'
fi
# Bound network waits without interrupting an update of the working tree.
timeout 90 git fetch --quiet --no-tags --no-recurse-submodules origin \
    'refs/heads/master:refs/remotes/origin/master' || fail 'Cannot fetch origin/master non-interactively.'
before=$(git rev-parse --verify HEAD)
target=$(git rev-parse --verify 'refs/remotes/origin/master^{commit}')
if [[ -n $expected && $expected != "$target" ]]; then
    fail 'Requested commit is no longer the current origin/master. Skipping stale run.'
fi

git merge-base --is-ancestor "$before" "$target" || fail 'Server master has diverged or is ahead. Inspect manually.'
git diff --cached --quiet -- || fail 'There are staged changes on the server.'
git diff --quiet -- . ':(exclude)MVC/config_db.php' ':(exclude).htaccess' || fail 'There are local changes on the server.'
# These files have server-only overrides and may be marked assume-unchanged.
git diff --quiet "$before" "$target" -- .htaccess || fail 'Apache configuration changed upstream. Review manually.'
git diff --quiet "$before" "$target" -- MVC/config_db.php || fail 'Database configuration changed upstream. Review manually.'

php_bin=${PHP_BIN:-/usr/bin/php74}
[[ -x $php_bin ]] || fail "PHP CLI not found: $php_bin"
git diff --name-only --no-renames --diff-filter=AMT -z "$before" "$target" |
while IFS= read -r -d '' path; do
    # In particular, never replace an ignored file (e.g. a generated invoice).
    if [[ -e $path || -L $path ]] && ! git --literal-pathspecs ls-files --error-unmatch -- "$path" >/dev/null 2>&1; then
        fail "Untracked path would be replaced: $path"
    fi
    case "$path" in
        *.php|*.PHP)
            git show "$target:$path" | "$php_bin" -n -l >/dev/null || fail "PHP syntax error: $path"
            ;;
    esac
done

if [[ $mode == --check ]]; then
    printf 'Checks passed. Server %.12s, origin/master %.12s. No files deployed.\n' "$before" "$target"
    exit 0
fi

[[ $mode == --deploy && -n $expected ]] || fail 'Deployment requires a checked commit.'
if [[ $before == "$target" ]]; then
    printf 'Already deployed %.12s\n' "$target"
    exit 0
fi
[[ $(git symbolic-ref --quiet HEAD) == refs/heads/master && $(git rev-parse HEAD) == "$before" ]] ||
    fail 'Checkout changed during checks.'
git merge --quiet --ff-only --no-overwrite-ignore "$target"
[[ $(git rev-parse HEAD) == "$expected" ]] || fail 'Deployment verification failed.'
printf 'adminka deployed master %.12s -> %.12s\n' "$before" "$target"
