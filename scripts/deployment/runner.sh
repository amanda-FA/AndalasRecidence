#!/usr/bin/env bash
# PHP/streamed Bash fragments are deliberately single-quoted, not expanded here.
# shellcheck disable=SC2016
set -Eeuo pipefail
set +x
umask 077
SCRIPT_DIR=$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd -P)

fail() { printf 'Delivery blocked: %s\n' "$*" >&2; exit 1; }
OPERATION=${OPERATION:-delivery}
[[ $OPERATION == delivery || $OPERATION == diagnostics || $OPERATION == recovery ]] || fail 'Invalid operation.'
[[ ${GITHUB_REF:-} == refs/heads/main && ${GITHUB_EVENT_NAME:-} == workflow_dispatch ]] || fail 'Only manual dispatch from main is accepted.'
[[ ${GITHUB_SHA:-} =~ ^[0-9a-f]{40}$ ]] || fail 'Missing verified commit identity.'
if [[ $OPERATION == delivery ]]; then [[ ${CI_RUN_ID:-} =~ ^[0-9]+$ ]] || fail 'Missing verified CI identity.'; fi
[[ ${GITHUB_RUN_ID:-} =~ ^[0-9]+$ && ${GITHUB_RUN_ATTEMPT:-} =~ ^[0-9]+$ ]] || fail 'Missing workflow run identity.'
[[ ${DRY_RUN:-} == true || ${DRY_RUN:-} == false ]] || fail 'dry_run must be explicitly true or false.'
SCHEMA_RECOVERY_PLAN=${SCHEMA_RECOVERY_PLAN:-none}
SCHEMA_RECOVERY_WRITERS_CONFIRMED=${SCHEMA_RECOVERY_WRITERS_CONFIRMED:-false}
SCHEMA_RECOVERY_WRITERS_AT=${SCHEMA_RECOVERY_WRITERS_AT:-0}
[[ $SCHEMA_RECOVERY_PLAN == none || $SCHEMA_RECOVERY_PLAN == housing-20261214 ]] || fail 'Invalid schema release plan.'
if [[ $OPERATION == recovery && $SCHEMA_RECOVERY_PLAN != none ]]; then
    [[ $SCHEMA_RECOVERY_WRITERS_CONFIRMED == true && $SCHEMA_RECOVERY_WRITERS_AT =~ ^[0-9]{10}$ ]] || fail 'Fresh writer evidence required for database recovery.'
    schema_age=$(($(date -u +%s) - SCHEMA_RECOVERY_WRITERS_AT))
    [[ $schema_age -ge 0 && $schema_age -le 900 ]] || fail 'Recovery writer confirmation expired.'
fi
CHECK_SESSION_PAGES=${CHECK_SESSION_PAGES:-false}
[[ $CHECK_SESSION_PAGES == true || $CHECK_SESSION_PAGES == false ]] || fail 'Invalid optional HTTP session-check flag.'
if [[ $SCHEMA_RECOVERY_PLAN != none ]]; then
    [[ $CHECK_SESSION_PAGES == false ]] || fail 'Schema operations require stateless health checks.'
fi
if [[ $OPERATION == diagnostics ]]; then
    [[ $DRY_RUN == true && $CHECK_SESSION_PAGES == false ]] || fail 'Diagnostics requires dry_run=true and stateless checks.'
elif [[ $OPERATION == recovery ]]; then
    [[ $DRY_RUN == false && $CHECK_SESSION_PAGES == false ]] || fail 'Recovery requires explicit dry_run=false and stateless checks.'
    [[ ${RECOVERY_TARGET:-} =~ ^[a-f0-9]{40}-[0-9]+-[0-9]+$ && ${RECOVERY_CONFIRMATION:-} == "RECOVER ${RECOVERY_TARGET:-}" ]] || fail 'Recovery requires an exact target release and matching RECOVER confirmation.'
fi
for name in SSH_HOST SSH_PORT SSH_USERNAME SSH_PRIVATE_KEY SSH_KNOWN_HOSTS DEPLOY_PATH; do
    [[ -n ${!name:-} ]] || fail "Required secret is not configured: $name"
done
[[ $SSH_HOST =~ ^[A-Za-z0-9][A-Za-z0-9.-]*$ && $SSH_USERNAME =~ ^[A-Za-z_][A-Za-z0-9_-]*$ ]] || fail 'Invalid SSH host/username format.'
[[ $SSH_PORT =~ ^[0-9]{1,5}$ && $SSH_PORT -ge 1 && $SSH_PORT -le 65535 ]] || fail 'Invalid SSH port.'
[[ $DEPLOY_PATH == /home/u977213750/domains/andalasresidence.hannahguesthouse.id ]] || fail 'Unexpected deployment path.'
if [[ $OPERATION != diagnostics ]]; then
[[ ${ACCOUNT_FREE_BYTES:-} =~ ^[1-9][0-9]{0,14}$ && ${ACCOUNT_QUOTA_CHECKED_AT:-} =~ ^[1-9][0-9]{9}$ ]] || fail 'Confirm account quota using the manual workflow inputs before SSH.'
[[ ${ACCOUNT_FREE_INODES:-} =~ ^[1-9][0-9]{0,14}$ ]] || fail 'Confirm free account inodes before SSH.'
quota_age=$(($(date -u +%s) - ACCOUNT_QUOTA_CHECKED_AT))
[[ $quota_age -ge 0 && $quota_age -le 900 ]] || fail 'Confirm a fresh hosting-account quota before SSH (maximum age: 15 minutes).'
fi
[[ ${WEB_PHP_VERSION:-} == 8.2 || ${WEB_PHP_VERSION:-} == 8.3 ]] || fail 'Confirm the website PHP version before SSH.'
[[ $(git rev-parse HEAD) == "$GITHUB_SHA" ]] || fail 'Checkout SHA mismatch.'

KEY_DIR=$RUNNER_TEMP/andalas-delivery-ssh
[[ ! -L $KEY_DIR && ! -L $KEY_DIR/key && ! -L $KEY_DIR/known_hosts ]] || fail 'Temporary SSH paths must not be symlinks.'
mkdir -p -- "$KEY_DIR"
chmod 700 -- "$KEY_DIR"
LAUNCH_REQUESTED=false
# Invoked indirectly by the EXIT trap; also verified by the key-cleanup test.
# shellcheck disable=SC2329
cleanup() {
    local status=$?
    rm -f -- "$KEY_DIR/key" "$KEY_DIR/known_hosts"
    if [[ $status -ne 0 && $LAUNCH_REQUESTED == true ]]; then
        printf '%s\n' 'The detached worker may still be running. Inspect its private status.json/worker.log and server lock before starting another delivery.' >&2
    fi
}
trap 'cleanup' EXIT
trap 'exit 130' HUP INT TERM
printf '%s\n' "$SSH_PRIVATE_KEY" > "$KEY_DIR/key"
printf '%s\n' "$SSH_KNOWN_HOSTS" > "$KEY_DIR/known_hosts"
chmod 600 -- "$KEY_DIR/key" "$KEY_DIR/known_hosts"
unset SSH_PRIVATE_KEY SSH_KNOWN_HOSTS
ssh-keygen -y -f "$KEY_DIR/key" >/dev/null
if [[ $SSH_PORT == 22 ]]; then lookup=$SSH_HOST; else lookup=[$SSH_HOST]:$SSH_PORT; fi
ssh-keygen -F "$lookup" -f "$KEY_DIR/known_hosts" >/dev/null || fail 'Verified known_hosts does not cover the selected host and port.'

SSH=(ssh -i "$KEY_DIR/key" -p "$SSH_PORT" -o BatchMode=yes -o IdentitiesOnly=yes
    -T -o ConnectionAttempts=1
    -o StrictHostKeyChecking=yes -o "UserKnownHostsFile=$KEY_DIR/known_hosts"
    -o ConnectTimeout=15 -o ServerAliveInterval=15 -o ServerAliveCountMax=4)
DEST=$SSH_USERNAME@$SSH_HOST
# printf %q is used only for local rsync's remote-shell parsing, never for data/secrets.
printf -v RSYNC_RSH '%q ' "${SSH[@]}"
# shellcheck source=operations.sh
source "$SCRIPT_DIR/operations.sh"
if [[ $OPERATION == diagnostics ]]; then
    run_diagnostic_operation observe ''
    exit 0
elif [[ $OPERATION == recovery ]]; then
    run_recovery_operation
    exit 0
fi
PAYLOAD=$RUNNER_TEMP/delivery-payload
METADATA_B64=$(base64 -w0 -- "$PAYLOAD/metadata.json")
RELEASE_ID=$GITHUB_RUN_ID-$GITHUB_RUN_ATTEMPT
REMOTE_STAGE=$DEPLOY_PATH/.delivery/staging/$GITHUB_SHA-$RELEASE_ID
# Every remote argument has been restricted to an allowlisted alphabet above.
ARGS="'$DEPLOY_PATH' '$GITHUB_SHA' '$RELEASE_ID' '$METADATA_B64' '$ACCOUNT_FREE_BYTES' '$ACCOUNT_QUOTA_CHECKED_AT' '$WEB_PHP_VERSION' '$ACCOUNT_FREE_INODES' '$CHECK_SESSION_PAGES'"

stream_preflight() {
    cat -- "$SCRIPT_DIR/common.sh"
    # Stream trusted probe source, avoiding both remote files and /dev/fd access
    # (which some shared-hosting PHP open_basedir policies disallow).
    printf '\nexport DELIVERY_PROBE_PHP=%s\n' "$(base64 -w0 -- "$SCRIPT_DIR/read_only.php")"
    cat <<'DELIVERY_BASH'
read_only_probe() {
    "$PHP_BIN" -r 'eval("?>".base64_decode(getenv("DELIVERY_PROBE_PHP"), true));' "$BASE" "$METADATA_B64" "$WEB_PHP_VERSION" "${1:-inspect}"
}
DELIVERY_BASH
    printf '\nexport DELIVERY_PLAN_PHP=%s\n' "$(base64 -w0 -- "$SCRIPT_DIR/migration_plan.php")"
    cat -- "$SCRIPT_DIR/preflight.sh"
    printf '\npreflight "$@"\n'
}

printf '%s\n' 'Running read-only server preflight (maximum 10 minutes).'
stream_preflight | timeout --signal=TERM --kill-after=5s 600s "${SSH[@]}" "$DEST" "bash -s -- $ARGS"
if [[ $DRY_RUN == true ]]; then
    for area in laravel public-build public-static; do
        case "$area" in
            laravel) target=$DEPLOY_PATH/laravel/ ;;
            public-build) target=$DEPLOY_PATH/public_html/build/ ;;
            public-static) target=$DEPLOY_PATH/public_html/ ;;
        esac
        timeout --signal=TERM --kill-after=5s 300s rsync -a --timeout=60 --no-owner --no-group --dry-run --safe-links --protect-args --itemize-changes --stats \
            -e "$RSYNC_RSH" -- "$PAYLOAD/$area/" "$DEST:$target" > "$RUNNER_TEMP/delivery-plan-$area.txt"
        printf '\nPlanned %s synchronization (preview plus statistics):\n' "$area"
        head -n 25 -- "$RUNNER_TEMP/delivery-plan-$area.txt"
        tail -n 16 -- "$RUNNER_TEMP/delivery-plan-$area.txt"
    done
    printf '%s\n' 'DRY RUN COMPLETE: no remote directory, dependency, cache, maintenance state or application file was changed.'
    exit 0
fi

run_diagnostic_operation observe ''
printf '%s\n' 'Preparing private staging; production application files are not being activated.'
timeout --signal=TERM --kill-after=5s 60s "${SSH[@]}" "$DEST" "umask 077; mkdir -p -- '$DEPLOY_PATH/.delivery/staging' '$DEPLOY_PATH/.delivery/backups'; chmod 700 -- '$DEPLOY_PATH/.delivery' '$DEPLOY_PATH/.delivery/staging' '$DEPLOY_PATH/.delivery/backups'; mkdir -- '$REMOTE_STAGE'"
printf '%s\n' 'Uploading the verified payload with compression, resumable partials and bounded transport retries.'
# shellcheck source=transfer.sh
source "$SCRIPT_DIR/transfer.sh"
upload_verified_payload
timeout --signal=TERM --kill-after=5s 120s rsync -a --timeout=60 --no-owner --no-group --safe-links --protect-args --include='/*.sh' --include='/*.php' --exclude='*' \
    -e "$RSYNC_RSH" -- "$SCRIPT_DIR/" "$DEST:$REMOTE_STAGE/control/"
# Revalidate main and the very same CI run immediately before activation.
printf '%s\n' 'Rechecking main and the exact successful CI run before requesting worker startup.'
python3 "$SCRIPT_DIR/ci_gate.py" --run-id "$CI_RUN_ID"
LAUNCH_REQUESTED=true
timeout --signal=TERM --kill-after=5s 45s "${SSH[@]}" "$DEST" "bash '$REMOTE_STAGE/control/deploy.sh' --launch $ARGS"
# shellcheck source=monitor.sh
source "$SCRIPT_DIR/schema_verify.sh"
source "$SCRIPT_DIR/monitor.sh"
monitor_delivery
