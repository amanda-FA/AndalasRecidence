#!/usr/bin/env bash
# PHP/streamed Bash fragments are deliberately single-quoted, not expanded here.
# shellcheck disable=SC2016

rollback_release() {
    local unit name recovery failed
    # Health may fail AFTER up. Restore maintenance BEFORE restoring any unit.
    ensure_maintenance || return 1
    verify_backup || return 1
    if [[ -d $BACKUP/database ]]; then
        [[ ${SCHEMA_ACTIVE:-false} == true && ! -e $STAGE/DATABASE_PUBLISHED ]] || return 1
    fi
    [[ -f $BACKUP/COMPLETE ]] || return 1
    if [[ ${SCHEMA_ACTIVE:-false} == true && ${LIVE_STARTED:-false} != true && ! -e $STAGE/DATABASE_CHANGED ]]; then
        [[ $(protected_fingerprint) == "$(cat -- "$BACKUP/protected.sha256")" ]] || return 1
        for unit in "${UNITS[@]}"; do diff -qr -- "$BACKUP/laravel/$unit" "$APP/$unit" > /dev/null || return 1; done
    METADATA_B64=$("$PHP_BIN" -r '
        $m=json_decode(file_get_contents($argv[1]),true,512,JSON_THROW_ON_ERROR);
        $m["migration_hashes"]=[];
        unset($m["database_plan"]);
        foreach(glob($argv[2]."/database/migrations/*.php") as $p) $m["migration_hashes"][pathinfo($p,PATHINFO_FILENAME)]=hash_file("sha256",$p);
        echo base64_encode(json_encode($m,JSON_THROW_ON_ERROR));' "$BACKUP/target.json" "$APP") || return 1
        schema_health_in_maintenance || return 1
        schema_publish || return 1
        health_check || { ensure_maintenance; return 1; }
        return 0
    fi
    recovery=$(mktemp -d "$STAGE/recovery.XXXXXXXX") || return 1
    failed=$(mktemp -d "$STAGE/failed.XXXXXXXX") || return 1
    mkdir -p -- "$recovery/laravel" "$failed/laravel" || return 1
    # Prepare a verified recovery copy before moving anything out of the active tree.
    for unit in "${UNITS[@]}"; do
        mkdir -p -- "$recovery/laravel/$(dirname -- "$unit")" || return 1
        cp -a -- "$BACKUP/laravel/$unit" "$recovery/laravel/$unit" || return 1
        diff -qr -- "$BACKUP/laravel/$unit" "$recovery/laravel/$unit" >/dev/null || return 1
    done
    cp -a -- "$BACKUP/public_html/build" "$recovery/build" || return 1
    for unit in "${UNITS[@]}"; do
        mkdir -p -- "$failed/laravel/$(dirname -- "$unit")" || return 1
        if [[ -e $APP/$unit ]]; then mv -- "$APP/$unit" "$failed/laravel/$unit" || return 1; fi
        mv -- "$recovery/laravel/$unit" "$APP/$unit" || return 1
    done
    if [[ -e $WEB/build ]]; then mv -- "$WEB/build" "$failed/build" || return 1; fi
    mv -- "$recovery/build" "$WEB/build" || return 1
    while IFS= read -r name; do
        validate_public_name "$name" || return 1
        if [[ -f $BACKUP/public_html/$name ]]; then
            mkdir -p -- "$WEB/$(dirname -- "$name")" || return 1
            cp -a -- "$BACKUP/public_html/$name" "$WEB/$name" || return 1
        elif grep -Fxq -- "$name" "$BACKUP/missing-public.lst"; then
            # Exact deployment-owned filename only; never delete a directory/tree.
            rm -f -- "$WEB/$name" || return 1
        else
            return 1
        fi
    done < "$BACKUP/public-targets.lst"
    for name in current.json public-files.lst; do
        if [[ -f $BACKUP/state/$name ]]; then
            cp -a -- "$BACKUP/state/$name" "$STATE/$name" || return 1
        else
            rm -f -- "$STATE/$name" || return 1
        fi
    done
    [[ $(protected_fingerprint) == "$(cat -- "$BACKUP/protected.sha256")" ]] || return 1
    if [[ ${SCHEMA_ACTIVE:-false} == true && -e $STAGE/DATABASE_CHANGED ]]; then
        schema_command restore || return 1
    fi
    # Use the restored release's migration inventory for its read-only health probe.
    METADATA_B64=$("$PHP_BIN" -r '
        $m=json_decode(file_get_contents($argv[1]),true,512,JSON_THROW_ON_ERROR);
        $m["migration_hashes"]=[];
        unset($m["database_plan"]);
        foreach(glob($argv[2]."/database/migrations/*.php") as $p) $m["migration_hashes"][pathinfo($p,PATHINFO_FILENAME)]=hash_file("sha256",$p);
        echo base64_encode(json_encode($m,JSON_THROW_ON_ERROR));' "$BACKUP/target.json" "$APP") || return 1
    cache_release || return 1
    read_only_probe health || return 1
    if [[ ${SCHEMA_ACTIVE:-false} == true ]]; then
        schema_health_in_maintenance || return 1
        schema_publish || return 1
    else
        (cd -- "$APP" && "$PHP_BIN" artisan up --no-interaction) || return 1
    fi
    if ! health_check; then
        ensure_maintenance || return 1
        return 1
    fi
    printf '%s\n' 'Rollback restored the previous release and passed its health checks.'
}
