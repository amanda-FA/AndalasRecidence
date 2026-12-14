#!/usr/bin/env bash
# Runner-only functions. A lost observation must never trigger deployment again.

monitor_record() {
    timeout --signal=TERM --kill-after=5s 35s "${SSH[@]}" -n "$DEST" \
        "bash '$REMOTE_STAGE/control/deploy.sh' --status '$DEPLOY_PATH' '$GITHUB_SHA' '$RELEASE_ID'"
}

monitor_delivery() {
    local deadline=$((SECONDS + 2400)) failures=0 last_phase='' heartbeat=$SECONDS
    local record result phase extra delay remaining observation_status
    while ((SECONDS < deadline)); do
        delay=10
        if record=$(monitor_record); then
            failures=0
            read -r result phase extra <<< "$record"
            [[ -z $extra && $phase =~ ^[a-z_]+$ && $record != *$'\n'* ]] || { fail 'Invalid server status response; inspect the private journal without relaunching.'; return 1; }
            if [[ $last_phase != "$phase" ]] || ((SECONDS - heartbeat >= 60)); then
                printf 'Server phase: %s; observed result: %s; monitoring remains bounded.\n' "$phase" "$result"
                last_phase=$phase
                heartbeat=$SECONDS
            fi
            if [[ $result == running && $phase == database_restore_validation ]]; then
                validate_schema_backup || return 1
            fi
            case "$result" in
                succeeded)
                    [[ $phase == complete ]] || { fail 'Inconsistent success journal; inspect the server without relaunching.'; return 1; }
                    printf 'Server delivery verified for %s.\n' "$GITHUB_SHA"; return 0 ;;
                rolled_back) fail 'Activation failed; the server verified rollback to the previous release.'; return 1 ;;
                failed|rollback_failed) fail "Server reported $result in phase $phase; inspect private status.json/worker.log before recovery."; return 1 ;;
                starting|running|unknown|interrupted) : ;;
                *) fail 'Unexpected server journal state; do not assume success or start a second deployment.'; return 1 ;;
            esac
        else
            observation_status=$?
            failures=$((failures + 1))
            printf 'SSH/status observation unavailable (%s/6, exit %s). Worker state is UNKNOWN; no restart or rollback is being requested.\n' "$failures" "$observation_status" >&2
            if ((failures >= 6)); then
                fail 'Monitoring stopped after six consecutive SSH/status failures. Deployment outcome is UNKNOWN; inspect the existing server release before any new delivery.'
                return 1
            fi
            delay=$((failures * 10))
            if ((delay > 30)); then delay=30; fi
        fi
        remaining=$((deadline - SECONDS))
        if ((remaining <= 0)); then break; fi
        if ((delay > remaining)); then delay=$remaining; fi
        sleep "$delay"
    done
    fail 'Monitoring deadline exceeded (40 minutes). Deployment outcome is UNKNOWN; inspect the private journal and lock. No automatic relaunch was attempted.'
    return 1
}
