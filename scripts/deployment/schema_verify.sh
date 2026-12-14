#!/usr/bin/env bash
# Runner-only isolated restore verification. No production credentials are downloaded.

schema_wait_for_mariadb() {
    local container=$1 deadline=$((SECONDS + 45))
    # The image starts a socket-only bootstrap server and shuts it down before
    # starting the real server. An authenticated TCP query skips that window.
    while ((SECONDS < deadline)); do
        if timeout 4s docker exec "$container" sh -c '
            MYSQL_PWD="$MARIADB_ROOT_PASSWORD" mariadb --protocol=TCP --host=127.0.0.1 \
                --connect-timeout=2 -uroot --execute="SELECT 1"
        ' > /dev/null 2>&1; then return 0; fi
        sleep 1
    done
    return 1
}

schema_backup_validation_failed() {
    printf 'Isolated restore validation step failed: %s.\n' "$1" >&2
    timeout 30s "${SSH[@]}" -n "$DEST" "umask 077; test ! -L '$REMOTE_STAGE/DATABASE_VALIDATION_FAILED' && printf failed > '$REMOTE_STAGE/DATABASE_VALIDATION_FAILED'" || true
    fail 'Isolated database restore verification failed; production migration not authorized.'
    return 1
}

validate_schema_backup() {
    local info backup validation container verification_password port failure=''
    validation=$RUNNER_TEMP/schema-verify-$GITHUB_RUN_ID-$GITHUB_RUN_ATTEMPT
    if [[ -f $validation/RECEIPT_SENT && ! -L $validation ]]; then return 0; fi
    [[ ! -e $validation ]] || { fail 'Unexpected database validation directory.'; return 1; }
    mkdir -m 700 -- "$validation" || return 1
    info=$(timeout --signal=TERM --kill-after=5s 35s "${SSH[@]}" -n "$DEST" \
        "'/opt/alt/php83/usr/bin/php' '$REMOTE_STAGE/control/schema_release.php' info '$DEPLOY_PATH' '$REMOTE_STAGE'") || return 1
    backup=$(printf '%s' "$info" | python3 -c 'import json,sys; print(json.load(sys.stdin)["backup"])') || return 1
    [[ $backup =~ ^[0-9]{8}T[0-9]{6}Z-$GITHUB_SHA-$RELEASE_ID$ ]] || { fail 'Untrusted database backup identity.'; return 1; }
    timeout --signal=TERM --kill-after=5s 120s rsync -az --timeout=60 --no-owner --no-group --safe-links --protect-args \
        -e "$RSYNC_RSH" -- "$DEST:$DEPLOY_PATH/.delivery/backups/$backup/database/" "$validation/" || return 1
    python3 - "$validation" <<'PY' || return 1
import hashlib, json, re, sys
from pathlib import Path
p = Path(sys.argv[1]); d = json.loads((p / 'digest.json').read_text())
for name, key in [('database.sql', 'sql_sha256'), ('snapshot.json', 'snapshot_sha256')]:
    if hashlib.sha256((p / name).read_bytes()).hexdigest() != d[key]:
        raise SystemExit('Downloaded database backup digest mismatch')
if re.search(rb'^\s*(?:CREATE\s+DATABASE|USE\s+)', (p / 'database.sql').read_bytes(), re.M | re.I):
    raise SystemExit('Database switching statements are forbidden')
PY
    verification_password=$(php -r 'echo bin2hex(random_bytes(32));') || return 1
    printf 'MARIADB_ROOT_PASSWORD=%s\n' "$verification_password" > "$validation/container.env"
    container=andalas-schema-verify-$GITHUB_RUN_ID-$GITHUB_RUN_ATTEMPT
    if ! docker run -d --name "$container" --env-file "$validation/container.env" -p 127.0.0.1::3306 \
        docker.io/library/mariadb@sha256:c4186ae3f2e420e9e378fdea6b641a17f353174bfc2f13317bb8c2adcc3164e5 \
        > "$validation/container.id" 2> "$validation/container.error"; then
        unset verification_password
        schema_backup_validation_failed container_start
        return 1
    fi
    if ! schema_wait_for_mariadb "$container"; then
        failure=database_readiness
    elif ! docker exec "$container" sh -c 'MYSQL_PWD="$MARIADB_ROOT_PASSWORD" mariadb --protocol=TCP --host=127.0.0.1 -uroot -e "CREATE DATABASE verification"' \
        > "$validation/create.log" 2>&1; then
        failure=database_create
    elif ! docker exec -i "$container" sh -c 'MYSQL_PWD="$MARIADB_ROOT_PASSWORD" mariadb --protocol=TCP --host=127.0.0.1 --binary-mode -uroot verification' \
        < "$validation/database.sql" > "$validation/restore.log" 2>&1; then
        failure=sql_import
    elif ! port=$(docker port "$container" 3306/tcp 2> "$validation/port.log") || [[ ! $port =~ ^127\.0\.0\.1:([0-9]+)$ ]]; then
        failure=loopback_port
    else
        port=${BASH_REMATCH[1]}
        if ! DELIVERY_VALIDATION_PASSWORD=$verification_password \
            DELIVERY_VALIDATION_DSN="mysql:host=127.0.0.1;port=$port;dbname=verification;charset=utf8mb4" \
            php scripts/deployment/schema_release.php verify-restored "$validation/snapshot.json"; then
            failure=fingerprint_verification
        fi
    fi
    if ! docker rm -fv "$container" > /dev/null 2>&1 && [[ -z $failure ]]; then failure=container_cleanup; fi
    unset verification_password
    if [[ -n $failure ]]; then
        schema_backup_validation_failed "$failure"
        return 1
    fi
    # Only the two verified hashes are sent back; SQL and row data never enter logs/artifacts.
    timeout --signal=TERM --kill-after=5s 35s "${SSH[@]}" "$DEST" \
        "umask 077; test ! -e '$REMOTE_STAGE/database-validation.json' && test ! -L '$REMOTE_STAGE/database-validation.next' && cat > '$REMOTE_STAGE/database-validation.next' && mv -- '$REMOTE_STAGE/database-validation.next' '$REMOTE_STAGE/database-validation.json'" \
        < "$validation/digest.json" || return 1
    printf verified > "$validation/RECEIPT_SENT"
    printf '%s\n' 'Frozen database backup restored in isolated MariaDB; all schema/row fingerprints verified.'
}
