#!/usr/bin/env bash
# Runner-side operations sharing runner.sh SSH identity, host verification and
# cleanup. Diagnostics never uploads controls or calls --launch/--recover.

stream_diagnostics() {
    cat -- "$SCRIPT_DIR/common.sh"
    printf '\nexport DELIVERY_DIAGNOSTICS_PHP=%s\n' "$(base64 -w0 -- "$SCRIPT_DIR/diagnostics.php")"
    cat -- "$SCRIPT_DIR/diagnostics.sh"
    printf '\nselect_php "$2"\ndiagnose_server "$1" "" 0 "$3" "$4"\n'
}

run_diagnostic_operation() {
    local purpose=$1 target=${2:-} report status verdict decision parsed
    if report=$(stream_diagnostics | timeout --signal=TERM --kill-after=5s 180s "${SSH[@]}" "$DEST" \
        "bash -s -- '$DEPLOY_PATH' '$WEB_PHP_VERSION' '$purpose' '$target'"); then status=0; else status=$?; fi
    # Never publish unverified SSH stdout (e.g. an unexpected login banner).
    if parsed=$(printf '%s' "$report" | python3 -c 'import json,sys; r=json.load(sys.stdin); v=r["verdict"]; d=r["recovery_readiness"] if sys.argv[1]=="recover" else v; assert v in ("GO","NO-GO","UNKNOWN") and d in ("GO","NO-GO","UNKNOWN"); print(v,d)' "$purpose" 2>/dev/null); then
        read -r verdict decision <<< "$parsed"
        printf 'Diagnostic verdict for Actual Deployment: %s\n%s\n' "$verdict" "$report"
        if [[ $purpose == recover ]]; then printf 'Recovery readiness: %s (separate from Actual Deployment).\n' "$decision"; fi
        if [[ -n ${GITHUB_STEP_SUMMARY:-} ]]; then
            printf '### Diagnostic verdict: %s\n\n```json\n%s\n```\n' "$verdict" "$report" >> "$GITHUB_STEP_SUMMARY"
        fi
    else
        printf '%s\n' 'Diagnostic verdict: UNKNOWN. No valid sanitized report received; do not deploy or recover.' >&2
        return 3
    fi
    if [[ $status -ne 0 ]]; then return "$status"; fi
    case "$decision" in GO) return 0 ;; NO-GO) return 2 ;; *) return 3 ;; esac
}

run_recovery_operation() {
    local target_sha=${RECOVERY_TARGET:0:40} target_release=${RECOVERY_TARGET:41}
    local control_id=$GITHUB_SHA-$GITHUB_RUN_ID-$GITHUB_RUN_ATTEMPT control stage
    control=$DEPLOY_PATH/.delivery/recovery-control/$control_id
    stage=$DEPLOY_PATH/.delivery/staging/$RECOVERY_TARGET
    run_diagnostic_operation recover "$RECOVERY_TARGET" || return $?
    # Quota snapshot is mandatory; recovery retains copies rather than deleting
    # failed files. A fresh server capacity check occurs again under the lock.
    timeout --signal=TERM --kill-after=5s 60s "${SSH[@]}" "$DEST" \
        "umask 077; test ! -L '$DEPLOY_PATH/.delivery/recovery-control' && mkdir -p -- '$DEPLOY_PATH/.delivery/recovery-control' && mkdir -- '$control'" || return $?
    timeout --signal=TERM --kill-after=5s 120s rsync -a --timeout=60 --no-owner --no-group --safe-links --protect-args \
        --include='/*.sh' --include='/*.php' --exclude='*' -e "$RSYNC_RSH" -- "$SCRIPT_DIR/" "$DEST:$control/" || return $?
    LAUNCH_REQUESTED=true
    # SSH waits for the supervised job; nohup also protects recovery if the
    # observing connection disappears. Raw recovery output remains private.
    if timeout --signal=TERM --kill-after=5s 2450s "${SSH[@]}" "$DEST" \
        "bash -s -- '$DEPLOY_PATH' '$control_id' '$RECOVERY_TARGET' '$target_sha' '$target_release' '$WEB_PHP_VERSION' '$ACCOUNT_FREE_BYTES' '$ACCOUNT_FREE_INODES' '$ACCOUNT_QUOTA_CHECKED_AT' '${SCHEMA_RECOVERY_PLAN:-none}' '${SCHEMA_RECOVERY_WRITERS_CONFIRMED:-false}' '${SCHEMA_RECOVERY_WRITERS_AT:-0}'" <<'RECOVERY_BASH'
set -Eeuo pipefail
base=$1; control=$base/.delivery/recovery-control/$2; stage=$base/.delivery/staging/$3
[[ -d $stage && ! -L $stage && ! -L $control && ! -L $control/supervisor.pid && ! -L $control/recovery.log ]]
export RECOVERY_ACCOUNT_FREE_BYTES=$7 RECOVERY_ACCOUNT_FREE_INODES=$8 RECOVERY_QUOTA_CHECKED_AT=$9
export SCHEMA_RECOVERY_PLAN=${10} SCHEMA_RECOVERY_WRITERS_CONFIRMED=${11} SCHEMA_RECOVERY_WRITERS_AT=${12}
nohup timeout --signal=TERM --kill-after=600s 1800s bash "$control/deploy.sh" --recover "$base" "$4" "$5" "$6" > "$control/recovery.log" 2>&1 < /dev/null &
supervisor=$!
printf '%s\n' "$supervisor" > "$control/supervisor.pid"
while jobs -pr | grep -Fxq -- "$supervisor"; do
    printf '%s\n' 'Recovery supervisor is running within its 30-minute deadline plus rollback grace; no second recovery is being launched.'
    sleep 15
done
if wait "$supervisor"; then
    printf '%s\n' 'Recovery completed: the rollback script verified the restored release and health checks.'
else
    printf '%s\n' 'Recovery did not report success; inspect the sanitized diagnostic report and private recovery log. No retry was attempted.' >&2
    exit 1
fi
RECOVERY_BASH
    then return 0; fi
    printf '%s\n' 'Recovery outcome is not confirmed. A lost SSH connection does not prove the supervised recovery stopped. Run Diagnostics before any further action.' >&2
    return 1
}
