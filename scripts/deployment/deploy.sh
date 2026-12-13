#!/usr/bin/env bash
# PHP fragments are deliberately single-quoted.
# shellcheck disable=SC2016
set -Eeuo pipefail
SCRIPT_DIR=$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd -P)
# shellcheck source=common.sh
source "$SCRIPT_DIR/common.sh"
# shellcheck source=preflight.sh
source "$SCRIPT_DIR/preflight.sh"
# shellcheck source=backup.sh
source "$SCRIPT_DIR/backup.sh"
# shellcheck source=health-check.sh
source "$SCRIPT_DIR/health-check.sh"
# shellcheck source=rollback.sh
source "$SCRIPT_DIR/rollback.sh"

LIVE_STARTED=false
MAINTENANCE_STARTED=false
JOURNAL_READY=false
BACKUP=''
PHASE=starting

recover_on_exit() {
    local status=$?
    trap - EXIT HUP INT TERM
    if [[ $status -eq 0 ]]; then return; fi
    set +e
    if [[ $LIVE_STARTED == true ]]; then
        PHASE=rolling_back
        journal running
        printf '%s\n' 'Delivery failed after activation started; attempting verified rollback.' >&2
        if rollback_release; then
            PHASE=recovered
            journal rolled_back
        else
            # Opening an incompletely restored release is unsafe. Keep maintenance.
            PHASE=manual_recovery_required
            journal rollback_failed
            printf '%s\n' 'ROLLBACK FAILED. Maintenance is retained. Use the documented --recover command with the verified private backup; do not start another deployment.' >&2
        fi
    elif [[ $MAINTENANCE_STARTED == true ]]; then
        if (cd -- "$APP" && "$PHP_BIN" artisan up --no-interaction); then
            journal failed
        else
            PHASE=manual_recovery_required
            journal rollback_failed
            printf '%s\n' 'Could not leave maintenance mode; manual recovery is required.' >&2
        fi
    else
        journal failed
    fi
    exit "$status"
}

acquire_lock() {
    [[ ! -L $STATE/deploy.lock ]] || { die 'Deployment lock is a symlink.'; return 1; }
    exec 9> "$STATE/deploy.lock"
    flock -n 9 || { die 'Another server deployment holds the lock.'; return 1; }
}

activate_release() {
    local public_list
    public_list=$(public_names) || { die 'Could not read the public asset inventory.'; return 1; }
    mkdir -p -- "$STAGE/displaced/laravel"
    for unit in "${UNITS[@]}"; do
        mkdir -p -- "$STAGE/displaced/laravel/$(dirname -- "$unit")"
        mv -- "$APP/$unit" "$STAGE/displaced/laravel/$unit"
        mv -- "$STAGE/laravel/$unit" "$APP/$unit"
    done
    mv -- "$WEB/build" "$STAGE/displaced/build"
    mv -- "$STAGE/public-build" "$WEB/build"
    while IFS= read -r name; do
        [[ -n $name ]] || continue
        validate_public_name "$name"
        (umask 022; mkdir -p -- "$WEB/$(dirname -- "$name")")
        chmod 644 -- "$STAGE/public-static/$name"
        mv -f -- "$STAGE/public-static/$name" "$WEB/$name"
    done <<< "$public_list"
    if [[ -n $public_list ]]; then
        printf '%s\n' "$public_list" > "$STAGE/new-public-files.lst"
    else
        : > "$STAGE/new-public-files.lst"
    fi
    while IFS= read -r name; do
        validate_public_name "$name"
        if ! grep -Fxq -- "$name" "$STAGE/new-public-files.lst"; then rm -f -- "$WEB/$name"; fi
    done < "$BACKUP/public-targets.lst"
}


deployment_main() {
    trap recover_on_exit EXIT
    trap 'exit 130' INT TERM
    preflight "$@"
    [[ -d $STAGE && -f $STAGE/metadata.json && -f $STAGE/FILES.sha256 ]] || die 'Private staging payload missing.'
    JOURNAL_READY=true
    PHASE=preflight_verified
    journal running
    [[ $(base64 -w0 -- "$STAGE/metadata.json") == "$METADATA_B64" ]] || die 'Staged metadata differs from the verified runner payload.'
    [[ -z $(find "$STAGE" -type l -print -quit) ]] || die 'Symlinks are not allowed in the staged release.'
    [[ $(stat -c %d -- "$BASE") == "$(stat -c %d -- "$APP")" && $(stat -c %d -- "$BASE") == "$(stat -c %d -- "$WEB")" ]] || die 'Activation requires one filesystem.'
    if [[ ${LOCK_HELD:-false} != true ]]; then acquire_lock; fi
    "$PHP_BIN" "$SCRIPT_DIR/verify_files.php" "$STAGE" "$STAGE/FILES.sha256" stage "$METADATA_B64"
    (cd -- "$STAGE/laravel" && "$PHP_BIN" "$COMPOSER_BIN" --no-plugins check-platform-reqs --no-dev)
    PHASE=backing_up
    journal running
    make_backup
    PHASE=backup_verified
    journal running

    MAINTENANCE_STARTED=true
    PHASE=maintenance
    journal running
    ensure_maintenance
    status=$(curl --silent --output /dev/null --write-out '%{http_code}' --connect-timeout 10 --max-time 20 "$SITE_URL/")
    [[ $status == 503 ]] || die 'The custom public entrypoint did not enforce maintenance mode.'
    LIVE_STARTED=true
    PHASE=activating
    journal running
    activate_release
    "$PHP_BIN" "$SCRIPT_DIR/verify_files.php" "$BASE" "$STAGE/FILES.sha256" live "$METADATA_B64"
    [[ $(protected_fingerprint) == "$(cat -- "$BACKUP/protected.sha256")" ]] || die 'Protected file/symlink fingerprints changed.'
    PHASE=rebuilding_cache
    journal running
    cache_release
    read_only_probe health
    (cd -- "$APP" && "$PHP_BIN" artisan up --no-interaction)
    PHASE=health_check
    journal running
    health_check
    printf '{"sha":"%s","completed_at":"%s","release_id":"%s"}\n' "$SHA" "$(date -u +%FT%TZ)" "$RELEASE_ID" > "$STATE/current.json.next"
    mv -- "$STATE/current.json.next" "$STATE/current.json"
    mv -- "$STAGE/new-public-files.lst" "$STATE/public-files.lst"
    PHASE=complete
    journal succeeded
    printf 'Delivery succeeded for commit %s. Previous application backup retained.\n' "$SHA"
}

launch_worker() {
    # No SSH/stdin dependency after launch; timeout bounds a disconnected worker.
    [[ ! -e $STAGE/supervisor.pid && ! -e $STAGE/status.json && ! -L $STAGE/worker.log ]] || { die 'This release was already launched; inspect its status instead of launching again.'; return 1; }
    nohup timeout --signal=TERM --kill-after=600s 1800s bash "$STAGE/control/deploy.sh" --worker "$@" \
        > "$STAGE/worker.log" 2>&1 < /dev/null &
    printf '%s\n' "$!" > "$STAGE/supervisor.pid"
    printf '%s\n' 'Detached server worker launched; status/log remain private in this release staging directory.'
}

worker_main() {
    init_paths "$1" "$2" "$3"
    [[ -d $STAGE && -f $STAGE/metadata.json ]] || die 'Staging directory is missing.'
    WEB_PHP_VERSION=$7
    CHECK_SESSION_PAGES=${9:-false}
    JOURNAL_READY=true
    trap recover_on_exit EXIT
    trap 'exit 130' INT TERM
    PHASE=acquiring_lock
    journal running
    acquire_lock
    LOCK_HELD=true
    deployment_main "$@"
}

worker_status() {
    init_paths "$1" "$2" "$3"
    local record result phase pid
    if [[ ! -f $STAGE/status.json ]]; then
        if [[ -f $STAGE/supervisor.pid ]]; then
            read -r pid < "$STAGE/supervisor.pid"
            if [[ $pid =~ ^[0-9]+$ ]] && ! kill -0 "$pid" 2>/dev/null; then printf 'interrupted starting\n'; return; fi
        fi
        printf 'starting\n'
        return
    fi
    record=$("$PHP_BIN" -r '
        $path=$argv[1];
        $s=json_decode(file_get_contents($path."/status.json"),true,512,JSON_THROW_ON_ERROR);
        echo $s["result"]," ",$s["phase"]," ",$s["worker_pid"],"\n";
        ' "$STAGE")
    read -r result phase pid <<< "$record"
    if [[ $result == running && $pid =~ ^[0-9]+$ ]] && ! kill -0 "$pid" 2>/dev/null; then result=interrupted; fi
    printf '%s %s\n' "$result" "$phase"
}

manual_recovery() {
    init_paths "$1" "$2" "$3"
    WEB_PHP_VERSION=$4
    select_php "$WEB_PHP_VERSION"
    CHECK_SESSION_PAGES=false
    [[ -f $STAGE/status.json && -f $STAGE/metadata.json ]] || die 'No durable recovery record exists for this release.'
    BACKUP=$("$PHP_BIN" -r '$s=json_decode(file_get_contents($argv[1]),true,512,JSON_THROW_ON_ERROR);echo $s["backup"];' "$STAGE/status.json")
    [[ $BACKUP != *'..'* && ! -L $BACKUP ]] || { die 'Recovery backup path is invalid.'; return 1; }
    BACKUP=$(realpath -e -- "$BACKUP") || return 1
    [[ $BACKUP == "$STATE/backups/"* ]] || { die 'Recovery backup path is outside the private backup root.'; return 1; }
    METADATA_B64=$(base64 -w0 -- "$STAGE/metadata.json")
    JOURNAL_READY=true
    acquire_lock
    PHASE=manual_recovery
    journal running
    trap 'ensure_maintenance; PHASE=manual_recovery_interrupted; journal rollback_failed; exit 130' INT TERM
    if rollback_release; then
        PHASE=recovered
        journal rolled_back
    else
        PHASE=manual_recovery_required
        journal rollback_failed
        die 'Manual recovery failed; keep maintenance and inspect the private log/backup.'
        return 1
    fi
}

if [[ ${BASH_SOURCE[0]} == "$0" ]]; then
    mode=${1:-}; shift || true
    case "$mode" in
        --launch) init_paths "$1" "$2" "$3"; launch_worker "$@" ;;
        --worker) worker_main "$@" ;;
        --status) worker_status "$@" ;;
        --recover) manual_recovery "$@" ;;
        *) die 'Use --launch, --status or --recover; direct foreground production activation is disabled.' ;;
    esac
fi
