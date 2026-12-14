#!/usr/bin/env bash
# Coordinated schema release. Ordinary deliveries retain the existing path.

schema_selected() {
    "$PHP_BIN" -r '$m=json_decode(base64_decode($argv[1],true),true);exit(($m["database_plan"]["id"]??"")==="housing-20261214"?0:1);' "${METADATA_B64:-}"
}

schema_command() {
    "$PHP_BIN" "$SCRIPT_DIR/schema_release.php" "$1" "$BASE" "$STAGE"
}

schema_drain() {
    local deadline=$((SECONDS + 600)) stable=0 i pid status
    "$PHP_BIN" "$SCRIPT_DIR/writer_drain.php" capture "$STAGE" "$APP" || return 1
    mkdir -p -- "$STAGE/drain-proof"
    while ((SECONDS < deadline)); do
        # Concurrent 503 challenges prove completion on each pre-existing single-thread worker.
        for i in 1 2 3 4; do
            "$PHP_BIN" -r '
                $n=trim(file_get_contents($argv[1]."/writer-nonce"));
                file_put_contents($argv[1]."/drain-proof/request-".$argv[2].".cfg",
                    "url = \"".$argv[3]."/?delivery_drain=".$n."&i=".$argv[2]."\"\nheader = \"X-Delivery-Drain: ".$n."\"\nheader = \"Cache-Control: no-cache\"\n");
                ' "$STAGE" "$i" "$SITE_URL" || return 1
            curl --silent --show-error --proto '=https' --tlsv1.2 --connect-timeout 5 --max-time 15 \
                --config "$STAGE/drain-proof/request-$i.cfg" --dump-header "$STAGE/drain-proof/header-$i" \
                --output /dev/null --write-out '%{http_code}' > "$STAGE/drain-proof/status-$i" 2> "$STAGE/drain-proof/error-$i" &
        done
        # Only our curl jobs run in this shell during drain.
        wait || true
        "$PHP_BIN" -r '
            $dir=$argv[1]; $n=trim(file_get_contents($dir."/writer-nonce"));
            $acks=json_decode(file_get_contents($dir."/writer-acks.json"),true,512,JSON_THROW_ON_ERROR);
            $parents=json_decode(file_get_contents($dir."/writer-parents.json"),true,512,JSON_THROW_ON_ERROR);
            for($i=1;$i<=4;$i++) {
                if(trim(file_get_contents($dir."/drain-proof/status-".$i))!=="503") continue;
                $h=file_get_contents($dir."/drain-proof/header-".$i);
                if(preg_match("/^X-Delivery-Proof:\\s*([a-f0-9]+)\\s*$/mi",$h,$proof)
                    && hash_equals($n,$proof[1]) && preg_match("/^X-Delivery-Worker:\\s*([0-9]+)\\s*$/mi",$h,$pid)) {
                    $acks[]=(int)$pid[1];
                    if (preg_match("/^X-Delivery-SAPI:\\s*litespeed\\s*$/mi",$h)
                        && preg_match("/^X-Delivery-Parent:\\s*([0-9]+)\\s*$/mi",$h,$parent)
                        && (int)$parent[1]>1 && $parent[1]!==$pid[1]) $parents[(int)$parent[1]][(int)$pid[1]]=true;
                }
            }
            file_put_contents($dir."/writer-acks.json",json_encode(array_values(array_unique($acks)),JSON_THROW_ON_ERROR));
            file_put_contents($dir."/writer-parents.json",json_encode($parents,JSON_THROW_ON_ERROR));
            ' "$STAGE" || return 1
        if "$PHP_BIN" "$SCRIPT_DIR/writer_drain.php" check "$STAGE" "$APP" && schema_command writers; then
            stable=$((stable + 1))
            if ((stable >= 5)); then return 0; fi
        else
            status=$?
            if [[ $status != 2 ]]; then return "$status"; fi
            stable=0
        fi
        sleep 2
    done
    die 'Writer drain cannot be proven within PHP request limits; no database migration allowed.'
}

schema_seal_backup() {
    (cd -- "$BACKUP" && find . -type f ! -path './CHECKSUMS.sha256' ! -path './COMPLETE' -print0 \
        | LC_ALL=C sort -z | xargs -0 sha256sum > CHECKSUMS.sha256) || return 1
    verify_backup
}

schema_capture_and_migrate() {
    local deadline=$((SECONDS + 300))
    printf '%s' "$BACKUP" > "$STAGE/schema-backup-path"
    progress database_backup
    schema_command capture || return 1
    schema_seal_backup || return 1
    progress database_restore_validation
    while [[ ! -f $STAGE/database-validation.json ]]; do
        [[ ! -e $STAGE/DATABASE_VALIDATION_FAILED ]] || { die 'Isolated database restore verification failed.'; return 1; }
        ((SECONDS < deadline)) || { die 'Database validation receipt timed out; migration not started.'; return 1; }
        sleep 2
    done
    # Receipt is bound to both dump and private row/schema snapshot digests.
    "$PHP_BIN" -r '
        $r=json_decode(file_get_contents($argv[1]),true,512,JSON_THROW_ON_ERROR);
        $d=json_decode(file_get_contents($argv[2]."/digest.json"),true,512,JSON_THROW_ON_ERROR);
        if($r!==$d) exit(1);
        ' "$STAGE/database-validation.json" "$BACKUP/database" || return 1
    cp -- "$STAGE/database-validation.json" "$BACKUP/database/RESTORE_VERIFIED.json" || return 1
    schema_seal_backup || return 1
    schema_command writers || return 1
    progress migrating_database
    LIVE_STARTED=true
    schema_command migrate || return 1
    progress database_verified
}

schema_health_in_maintenance() {
    local secret status asset assets
    # A new private bypass is for stateless health only, never homepage/session requests.
    if [[ ! -f $STAGE/schema-health-secret ]]; then
        "$PHP_BIN" -r 'echo bin2hex(random_bytes(32));' > "$STAGE/schema-health-secret" || return 1
    fi
    secret=$(cat -- "$STAGE/schema-health-secret")
    (cd -- "$APP" && "$PHP_BIN" artisan down --render=errors::503 --secret="$secret" --retry=30 --no-interaction) \
        > "$STAGE/schema-health.private.log" 2>&1 || return 1
    cp -- "$APP/storage/framework/down" "$STAGE/down" || return 1
    cp -- "$APP/storage/framework/maintenance.php" "$STAGE/maintenance.php" || return 1
    "$PHP_BIN" -r 'file_put_contents($argv[1],"url = \"".$argv[2]."/".$argv[3]."\"\n");' \
        "$STAGE/schema-health.cfg" "$SITE_URL" "$secret" || return 1
    status=$(curl --silent --show-error --proto '=https' --tlsv1.2 --connect-timeout 10 --max-time 20 \
        --config "$STAGE/schema-health.cfg" --cookie-jar "$STAGE/schema-health.cookies" --output /dev/null --write-out '%{http_code}') || return 1
    [[ $status == 302 ]] || { die 'Maintenance bypass did not authenticate.'; return 1; }
    read_only_probe health || return 1
    assets=$("$PHP_BIN" -r '$m=json_decode(file_get_contents($argv[1]),true,512,JSON_THROW_ON_ERROR);foreach(["resources/js/app.js","resources/css/app.css"] as $k)echo "/build/".$m[$k]["file"],"\n";' "$WEB/build/manifest.json") || return 1
    while IFS= read -r asset; do
        [[ $asset =~ ^/[A-Za-z0-9_./+-]+$ && $asset != *'..'* ]] || return 1
        status=$(curl --silent --show-error --proto '=https' --tlsv1.2 --connect-timeout 10 --max-time 20 \
            --cookie "$STAGE/schema-health.cookies" --output /dev/null --write-out '%{http_code}' "$SITE_URL$asset") || return 1
        [[ $status == 200 ]] || return 1
    done <<< "$(printf '/up\n/build/manifest.json\n%s' "$assets")"
    # Unauthenticated users must still be blocked before publication.
    status=$(curl --silent --output /dev/null --write-out '%{http_code}' --connect-timeout 10 --max-time 20 "$SITE_URL/") || return 1
    [[ $status == 503 ]] || { die 'Maintenance no longer protects ordinary traffic.'; return 1; }
}

schema_publish() {
    # From here, new writes are possible. Never restore an older DB snapshot blindly.
    printf '%s\n' 'publication requested' > "$STAGE/DATABASE_PUBLISHED"
    (cd -- "$APP" && "$PHP_BIN" artisan up --no-interaction) || return 1
}
