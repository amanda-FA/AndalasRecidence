#!/usr/bin/env bash
# Runner only. Immutable payload, one private staging directory and one shared
# time budget: retries never launch a worker or refresh the quota attestation.

upload_verified_payload() {
    local budget=900 quota_remaining deadline remaining attempt status delay
    quota_remaining=$((ACCOUNT_QUOTA_CHECKED_AT + 900 - $(date -u +%s) - 60))
    if ((quota_remaining < budget)); then budget=$quota_remaining; fi
    if ((budget <= 0)); then
        printf '%s\n' 'Upload blocked: quota confirmation is too close to expiry. Dispatch again with a fresh account check.' >&2
        return 124
    fi
    deadline=$((SECONDS + budget))
    printf 'Payload upload: compression enabled; shared budget %ss (maximum 900s), idle timeout 60s; partials retained outside managed application units.\n' "$budget"
    for ((attempt=1; attempt<=3; attempt++)); do
        remaining=$((deadline - SECONDS))
        if ((remaining <= 0)); then return 124; fi
        printf '[%s] Transfer attempt %s/3; %ss remaining; aggregate progress and final statistics follow.\n' "$(date -u +%FT%TZ)" "$attempt" "$remaining"
        # Reuse identical managed files from the live tree as COPY-only basis.
        # --checksum handles checkout mtime differences; final SHA-256 is still
        # mandatory. Never use --link-dest: activation must not share live inodes.
        if timeout --signal=TERM --kill-after=5s "${remaining}s" rsync -a --checksum --copy-dest="$DEPLOY_PATH" --compress --compress-level=3 \
            --timeout=60 --partial-dir="$REMOTE_STAGE/.transfer-partials" --info=progress2,stats2 --outbuf=L \
            --no-owner --no-group --safe-links --protect-args -e "$RSYNC_RSH" -- "$PAYLOAD/" "$DEST:$REMOTE_STAGE/"; then
            printf '[%s] Payload transfer finished; server checksum and locked safety checks remain mandatory before activation.\n' "$(date -u +%FT%TZ)"
            return 0
        else status=$?; fi
        printf '[%s] Transfer attempt %s ended with exit %s; no worker has been launched.\n' "$(date -u +%FT%TZ)" "$attempt" "$status" >&2
        # Only transport/protocol failures are retryable. A hard deadline, bad
        # options, permission/disk errors or missing source fail immediately.
        case "$status" in 10|12|30|35|255) : ;; *) return "$status" ;; esac
        if ((attempt == 3)); then return "$status"; fi
        delay=$((attempt * 5))
        if ((deadline - SECONDS <= delay)); then return 124; fi
        printf 'Retrying the same immutable payload/staging after %ss; completed files and saved partial data can be reused.\n' "$delay"
        sleep "$delay"
    done
}
