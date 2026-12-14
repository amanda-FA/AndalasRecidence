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
# shellcheck source=diagnostics.sh
source "$SCRIPT_DIR/diagnostics.sh"
# shellcheck source=schema.sh
source "$SCRIPT_DIR/schema.sh"
SCHEMA_ACTIVE=false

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
    JOURNAL_EXIT_CODE=$status
    printf '[%s] Delivery exited with code %s in phase %s. Inspect this private log; do not relaunch blindly.\n' "$(date -u +%FT%TZ)" "$status" "$PHASE" >&2
    if [[ $SCHEMA_ACTIVE == true && -e $STAGE/DATABASE_PUBLISHED ]]; then
        ensure_maintenance
        PHASE=manual_recovery_required
        journal rollback_failed
        printf '%s\n' 'Publication may have admitted new writes. Maintenance retained; automatic DB snapshot restore is forbidden.' >&2
    elif [[ $LIVE_STARTED == true ]]; then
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
    elif [[ $MAINTENANCE_STARTED == true && $SCHEMA_ACTIVE == true ]]; then
        if rollback_release; then
            PHASE=recovered
            journal rolled_back
        else
            PHASE=manual_recovery_required
            journal rollback_failed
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
    local lock_status
    [[ ! -L $STATE/deploy.lock ]] || { die 'Deployment lock is a symlink.'; return 1; }
    # Never unlink this file: another process may still hold its inode locked.
    exec 9>> "$STATE/deploy.lock" || { die 'Cannot open the deployment lock; inspect permissions and filesystem.'; return 1; }
    if flock -n -E 75 9; then
        return 0
    else
        lock_status=$?
    fi
    if [[ $lock_status -eq 75 ]]; then
        die 'Deployment lock is busy; another process still holds it. No activation was attempted.'
    else
        die "Deployment locking failed (flock exit $lock_status); inspect utility/filesystem support, not just lock contention."
    fi
    return 1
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
    if [[ $JOURNAL_READY == true ]]; then progress worker_preflight; fi
    preflight "$@"
    [[ -d $STAGE && -f $STAGE/metadata.json && -f $STAGE/FILES.sha256 ]] || die 'Private staging payload missing.'
    JOURNAL_READY=true
    progress preflight_verified
    [[ $(base64 -w0 -- "$STAGE/metadata.json") == "$METADATA_B64" ]] || die 'Staged metadata differs from the verified runner payload.'
    [[ -z $(find "$STAGE" -type l -print -quit) ]] || die 'Symlinks are not allowed in the staged release.'
    [[ $(stat -c %d -- "$BASE") == "$(stat -c %d -- "$APP")" && $(stat -c %d -- "$BASE") == "$(stat -c %d -- "$WEB")" ]] || die 'Activation requires one filesystem.'
    if [[ ${LOCK_HELD:-false} != true ]]; then acquire_lock; fi
    "$PHP_BIN" "$SCRIPT_DIR/verify_files.php" "$STAGE" "$STAGE/FILES.sha256" stage "$METADATA_B64"
    (cd -- "$STAGE/laravel" && "$PHP_BIN" "$COMPOSER_BIN" --no-plugins check-platform-reqs --no-dev)
    progress backing_up
    make_backup
    progress backup_verified
    if schema_selected; then SCHEMA_ACTIVE=true; fi

    MAINTENANCE_STARTED=true
    progress maintenance
    ensure_maintenance
    status=$(curl --silent --output /dev/null --write-out '%{http_code}' --connect-timeout 10 --max-time 20 "$SITE_URL/")
    [[ $status == 503 ]] || die 'The custom public entrypoint did not enforce maintenance mode.'
    if [[ $SCHEMA_ACTIVE == true ]]; then
        progress writer_drain
        schema_drain
        schema_capture_and_migrate
    fi
    LIVE_STARTED=true
    progress activating
    activate_release
    "$PHP_BIN" "$SCRIPT_DIR/verify_files.php" "$BASE" "$STAGE/FILES.sha256" live "$METADATA_B64"
    [[ $(protected_fingerprint) == "$(cat -- "$BACKUP/protected.sha256")" ]] || die 'Protected file/symlink fingerprints changed.'
    progress rebuilding_cache
    cache_release
    read_only_probe health
    if [[ $SCHEMA_ACTIVE == true ]]; then
        schema_health_in_maintenance
        schema_publish
    else
        (cd -- "$APP" && "$PHP_BIN" artisan up --no-interaction)
    fi
    progress health_check
    health_check
    printf '{"sha":"%s","completed_at":"%s","release_id":"%s"}\n' "$SHA" "$(date -u +%FT%TZ)" "$RELEASE_ID" > "$STATE/current.json.next"
    mv -- "$STATE/current.json.next" "$STATE/current.json"
    mv -- "$STAGE/new-public-files.lst" "$STATE/public-files.lst"
    progress complete succeeded
    printf 'Delivery succeeded for commit %s. Previous application backup retained.\n' "$SHA"
}

launch_worker() {
    local supervisor attempt supervisor_status
    # No SSH/stdin dependency after launch; timeout bounds a disconnected worker.
    [[ ! -e $STAGE/supervisor.pid && ! -e $STAGE/status.json && ! -L $STAGE/worker.log ]] || { die 'This release was already launched; inspect its status instead of launching again.'; return 1; }
    nohup timeout --signal=TERM --kill-after=600s 1800s bash "$STAGE/control/deploy.sh" --worker "$@" \
        > "$STAGE/worker.log" 2>&1 < /dev/null &
    supervisor=$!
    printf '%s\n' "$supervisor" > "$STAGE/supervisor.pid"
    for ((attempt=0; attempt<10; attempt++)); do
        if [[ -s $STAGE/status.json ]]; then
            printf '%s\n' 'Server worker initialized its private journal; the monitor will verify the final result.'
            return 0
        fi
        # This shell owns the child job. Its job table + wait give an actual exit
        # status without treating a restricted kill(0)/PID view as proof of death.
        if ! jobs -pr | grep -Fxq -- "$supervisor"; then
            if wait "$supervisor"; then supervisor_status=0; else supervisor_status=$?; fi
            die "Worker supervisor exited (code $supervisor_status) before creating a journal; inspect private worker.log. No automatic relaunch."
            return 1
        fi
        sleep 0.2
    done
    printf '%s\n' 'Worker launch requested; journal initialization is not yet confirmed. Monitoring without relaunch.'
}

worker_main() {
    init_paths "$1" "$2" "$3"
    [[ -d $STAGE && -f $STAGE/metadata.json ]] || die 'Staging directory is missing.'
    WEB_PHP_VERSION=$7
    select_php "$WEB_PHP_VERSION"
    CHECK_SESSION_PAGES=${9:-false}
    JOURNAL_READY=true
    trap recover_on_exit EXIT
    trap 'exit 130' INT TERM
    progress acquiring_lock
    acquire_lock
    LOCK_HELD=true
    progress lock_acquired
    progress previous_release_check
    previous_release_guard
    deployment_main "$@"
}

worker_status() {
    init_paths "$1" "$2" "$3"
    if [[ ! -f $STAGE/status.json ]]; then
        printf 'unknown starting\n'
        return
    fi
    # Journal observation is not authorization to recover/redeploy. In particular,
    # /proc restrictions and PID reuse must never manufacture a terminal failure.
    "$PHP_BIN" "$SCRIPT_DIR/status.php" "$STAGE/status.json" "$SHA" "$RELEASE_ID"
}

manual_recovery() {
    init_paths "$1" "$2" "$3"
    WEB_PHP_VERSION=$4
    select_php "$WEB_PHP_VERSION"
    CHECK_SESSION_PAGES=false
    [[ -f $STAGE/status.json && -f $STAGE/metadata.json ]] || die 'No durable recovery record exists for this release.'
    BACKUP=$("$PHP_BIN" -r '$s=json_decode(file_get_contents($argv[1]),true,512,JSON_THROW_ON_ERROR);echo $s["backup"];' "$STAGE/status.json")
    [[ -n $BACKUP ]] || { die 'This release has no backup; do not run rollback for a pre-activation failure.'; return 1; }
    [[ $BACKUP != *'..'* && ! -L $BACKUP ]] || { die 'Recovery backup path is invalid.'; return 1; }
    BACKUP=$(realpath -e -- "$BACKUP") || return 1
    [[ $BACKUP == "$STATE/backups/"* ]] || { die 'Recovery backup path is outside the private backup root.'; return 1; }
    METADATA_B64=$(base64 -w0 -- "$STAGE/metadata.json")
    JOURNAL_READY=true
    acquire_lock
    LOCK_HELD=true
    # Inspect the raw failed journal using this trusted revision, not its old
    # staging helper. Never overwrite that journal before the safety decision.
    diagnose_server "$BASE" '' "$$" recover_guard "${STAGE##*/}"
    recovery_capacity
    if [[ -d $BACKUP/database ]]; then
        [[ ${SCHEMA_RECOVERY_PLAN:-none} == housing-20261214 && ${SCHEMA_RECOVERY_WRITERS_CONFIRMED:-false} == true
            && ${SCHEMA_RECOVERY_WRITERS_AT:-0} =~ ^[0-9]{10}$ && ! -e $STAGE/DATABASE_PUBLISHED ]] || die 'Schema recovery requires a fresh writer confirmation and a pre-publication release.'
        local schema_age=$(($(date -u +%s) - SCHEMA_RECOVERY_WRITERS_AT))
        [[ $schema_age -ge 0 && $schema_age -le 900 ]] || die 'Schema recovery writer evidence expired.'
        SCHEMA_ACTIVE=true
        ensure_maintenance
        schema_drain
    fi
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
