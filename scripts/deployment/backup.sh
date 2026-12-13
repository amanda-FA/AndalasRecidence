#!/usr/bin/env bash

make_backup() {
    local unit name public_list
    BACKUP=$STATE/backups/$(date -u +%Y%m%dT%H%M%SZ)-$SHA-$RELEASE_ID
    [[ ! -e $BACKUP ]] || die 'Backup destination already exists.'
    mkdir -p -- "$BACKUP/laravel" "$BACKUP/public_html" "$BACKUP/state"
    for unit in "${UNITS[@]}"; do
        mkdir -p -- "$BACKUP/laravel/$(dirname -- "$unit")"
        cp -a -- "$APP/$unit" "$BACKUP/laravel/$unit"
        diff -qr -- "$APP/$unit" "$BACKUP/laravel/$unit" >/dev/null
    done
    cp -a -- "$WEB/build" "$BACKUP/public_html/build"
    diff -qr -- "$WEB/build" "$BACKUP/public_html/build" >/dev/null
    public_list=$(
        public_names || exit 1
        if [[ -f $STATE/public-files.lst ]]; then cat -- "$STATE/public-files.lst" || exit 1; fi
    ) || { die 'Could not read the public backup inventory.'; return 1; }
    if [[ -n $public_list ]]; then
        printf '%s\n' "$public_list" | sort -u > "$BACKUP/public-targets.lst"
    else
        : > "$BACKUP/public-targets.lst"
    fi
    : > "$BACKUP/missing-public.lst"
    while IFS= read -r name; do
        [[ -n $name ]] || continue
        validate_public_name "$name"
        if [[ -e $WEB/$name ]]; then
            [[ -f $WEB/$name ]] || die 'Static backup target is not a regular file.'
            mkdir -p -- "$BACKUP/public_html/$(dirname -- "$name")"
            cp -a -- "$WEB/$name" "$BACKUP/public_html/$name"
            cmp -- "$WEB/$name" "$BACKUP/public_html/$name" >/dev/null
        else
            printf '%s\n' "$name" >> "$BACKUP/missing-public.lst"
        fi
    done < "$BACKUP/public-targets.lst"
    for name in current.json public-files.lst; do
        if [[ -f $STATE/$name ]]; then cp -a -- "$STATE/$name" "$BACKUP/state/$name"; fi
    done
    protected_fingerprint > "$BACKUP/protected.sha256"
    cp -- "$STAGE/metadata.json" "$BACKUP/target.json"
    (cd -- "$BACKUP" && find . -type f ! -path './CHECKSUMS.sha256' ! -path './COMPLETE' -print0 \
        | LC_ALL=C sort -z | xargs -0 sha256sum > CHECKSUMS.sha256)
    verify_backup
    printf '%s\n' "$SHA" > "$BACKUP/COMPLETE"
    printf 'Application backup verified: %s\n' "$(basename -- "$BACKUP")"
}

verify_backup() {
    [[ -f $BACKUP/CHECKSUMS.sha256 && -f $BACKUP/protected.sha256 ]] || return 1
    (cd -- "$BACKUP" && sha256sum --check --quiet CHECKSUMS.sha256) || return 1
}
