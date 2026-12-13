#!/usr/bin/env bash
# PHP/streamed Bash fragments are deliberately single-quoted, not expanded here.
# shellcheck disable=SC2016
set -Eeuo pipefail
umask 077

SCRIPT_DIR=$(cd -- "$(dirname -- "${BASH_SOURCE[0]:-./common.sh}")" && pwd -P)
UNITS=(app bootstrap config database/migrations database/seeders database/factories resources routes vendor artisan composer.json composer.lock)
SITE_URL=https://andalasresidence.hannahguesthouse.id

die() { printf 'Delivery blocked: %s\n' "$*" >&2; return 1; }

init_paths() {
    BASE=$1
    SHA=$2
    RELEASE_ID=$3
    [[ $BASE == /home/u977213750/domains/andalasresidence.hannahguesthouse.id ]] || { die 'Unexpected deployment root.'; return 1; }
    [[ $SHA =~ ^[0-9a-f]{40}$ && $RELEASE_ID =~ ^[0-9]+-[0-9]+$ ]] || { die 'Invalid release identity.'; return 1; }
    [[ -d $BASE && ! -L $BASE && $(realpath -e -- "$BASE") == "$BASE" ]] || { die 'Deployment root is not canonical.'; return 1; }
    APP=$BASE/laravel
    WEB=$BASE/public_html
    STATE=$BASE/.delivery
    STAGE=$STATE/staging/$SHA-$RELEASE_ID
    [[ ! -L $STATE && ! -L $STATE/staging && ! -L $STATE/backups && ! -L $STAGE ]] || { die 'Private deployment paths must not be symlinks.'; return 1; }
    PHP_BIN=$(command -v php) || { die 'PHP CLI is missing from this SSH/worker PATH.'; return 1; }
    COMPOSER_BIN=$(command -v composer) || { die 'Composer is missing from this SSH/worker PATH.'; return 1; }
}

check_layout() {
    local unit links
    [[ -d $APP && -d $WEB && ! -L $APP && ! -L $WEB ]] || { die 'Missing application/public roots.'; return 1; }
    [[ $(realpath -e -- "$APP") == "$BASE/laravel" && $(realpath -e -- "$WEB") == "$BASE/public_html" ]] || { die 'Unexpected resolved application roots.'; return 1; }
    [[ -f $APP/.env && ! -L $APP/.env && -d $APP/.git ]] || { die 'Production environment/Git metadata missing.'; return 1; }
    [[ -f $WEB/index.php && ! -L $WEB/index.php && -f $WEB/.htaccess && ! -L $WEB/.htaccess ]] || { die 'Custom entrypoint/configuration missing.'; return 1; }
    [[ -d $APP/storage && ! -L $APP/storage && -d $WEB/storage ]] || { die 'Persistent storage missing.'; return 1; }
    [[ -L $WEB/storage/gedung && $(realpath -e -- "$WEB/storage/gedung") == "$APP/storage/app/public/gedung" ]] || { die 'Custom gedung storage symlink is not intact.'; return 1; }
    [[ ! -e $APP/storage/framework/down && ! -e $APP/storage/framework/maintenance.php ]] || { die 'Application already in maintenance mode; resolve manually.'; return 1; }
    for unit in "${UNITS[@]}"; do
        [[ -e $APP/$unit && ! -L $APP/$unit ]] || { die "Missing or symlinked managed unit: $unit"; return 1; }
        [[ $(realpath -e -- "$APP/$unit") == "$APP/$unit" ]] || { die 'Managed unit resolves outside its canonical path.'; return 1; }
        links=$(find "$APP/$unit" -type l -print -quit) || { die 'Managed unit could not be inspected.'; return 1; }
        [[ -z $links ]] || { die 'Managed source/vendor contains a symlink; review persistence boundaries separately.'; return 1; }
    done
    [[ -d $APP/bootstrap/cache && -w $APP/bootstrap/cache && -w $APP/storage/framework && -w $APP/storage/framework/views ]] || { die 'Laravel runtime directories are not writable.'; return 1; }
    [[ -w $BASE && -w $APP && -w $APP/database && -w $WEB ]] || { die 'Release destination permissions are insufficient.'; return 1; }
    [[ -d $WEB/build && ! -L $WEB/build && -f $WEB/build/manifest.json ]] || { die 'Existing Vite build is missing or symlinked.'; return 1; }
    links=$(find "$WEB/build" -type l -print -quit) || { die 'Existing build could not be inspected.'; return 1; }
    [[ -z $links ]] || { die 'Existing build contains a symlink.'; return 1; }
    check_entrypoint || return 1
}

check_entrypoint() {
    grep -Fq 'usePublicPath(__DIR__)' "$WEB/index.php" || { die 'Custom public path not verified.'; return 1; }
    "$PHP_BIN" -r '
        $s=file_get_contents($argv[1]);
        $m=strpos($s,"../laravel/storage/framework/maintenance.php");
        $a=strpos($s,"../laravel/vendor/autoload.php");
        $b=strpos($s,"../laravel/bootstrap/app.php");
        exit($m!==false && $a!==false && $b!==false && $m<$a && $a<$b ? 0 : 1);
        ' "$WEB/index.php" || { die 'Custom maintenance include must precede autoload/bootstrap; review the protected index manually.'; return 1; }
}

read_only_probe() {
    "$PHP_BIN" "$SCRIPT_DIR/read_only.php" "$BASE" "$METADATA_B64" "$WEB_PHP_VERSION" "${1:-inspect}"
}

select_php() {
    [[ $1 == 8.2 || $1 == 8.3 ]] || { die 'Unsupported confirmed PHP version.'; return 1; }
    PHP_BIN=$(command -v php) || return 1
    if [[ $1 == 8.3 ]]; then PHP_BIN=/opt/alt/php83/usr/bin/php; fi
    [[ -x $PHP_BIN ]] || { die 'Confirmed PHP CLI is unavailable.'; return 1; }
}

ensure_maintenance() {
    # Reuse the rendered page even when a broken vendor/app cannot run Artisan.
    if [[ -f $STAGE/maintenance.php && -f $STAGE/down ]]; then
        cp -- "$STAGE/down" "$APP/storage/framework/down" || return 1
        cp -- "$STAGE/maintenance.php" "$APP/storage/framework/maintenance.php" || return 1
    else
        (cd -- "$APP" && "$PHP_BIN" artisan down --render=errors::503 --retry=30 --no-interaction) || return 1
        cp -- "$APP/storage/framework/down" "$STAGE/down" || return 1
        cp -- "$APP/storage/framework/maintenance.php" "$STAGE/maintenance.php" || return 1
    fi
}

journal() {
    [[ ${JOURNAL_READY:-false} == true ]] || return 0
    "$PHP_BIN" -r '
        $data=["result"=>$argv[2],"phase"=>$argv[3],"backup"=>$argv[4],"sha"=>$argv[5],
            "release_id"=>$argv[6],"web_php"=>$argv[7],"check_session_pages"=>$argv[8],
            "worker_pid"=>(int)$argv[9],"updated_at"=>gmdate("c"),
            "exit_code"=>($argv[10]==="" ? null : (int)$argv[10])];
        $stat=@file_get_contents("/proc/".$argv[9]."/stat");
        $end=$stat===false ? false : strrpos($stat,") ");
        $fields=$end===false ? [] : preg_split("/\\s+/",substr($stat,$end+2));
        $data["worker_start_ticks"]=$fields[19]??null;
        if(file_put_contents($argv[1].".next",json_encode($data,JSON_THROW_ON_ERROR))===false
            || !rename($argv[1].".next",$argv[1])) exit(1);
        ' "$STAGE/status.json" "$1" "${PHASE:-starting}" "${BACKUP:-}" "$SHA" "$RELEASE_ID" \
        "${WEB_PHP_VERSION:-8.2}" "${CHECK_SESSION_PAGES:-false}" "$$" "${JOURNAL_EXIT_CODE:-}"
}

progress() {
    PHASE=$1
    journal "${2:-running}"
    printf '[%s] Delivery phase: %s (%s).\n' "$(date -u +%FT%TZ)" "$PHASE" "${2:-running}"
}

check_quota_attestation() {
    [[ ${ACCOUNT_FREE_BYTES:-} =~ ^[1-9][0-9]{0,14}$ ]] || { die 'A verified hosting-account free-byte value is required (not df capacity).'; return 1; }
    [[ ${ACCOUNT_QUOTA_CHECKED_AT:-} =~ ^[1-9][0-9]{9}$ ]] || { die 'A verified quota-check Unix timestamp is required.'; return 1; }
    [[ ${ACCOUNT_FREE_INODES:-} =~ ^[1-9][0-9]{0,14}$ ]] || { die 'Verified free account inodes are required.'; return 1; }
    local now age
    now=$(date -u +%s)
    age=$((now - ACCOUNT_QUOTA_CHECKED_AT))
    [[ $age -ge 0 && $age -le 900 ]] || { die 'Account quota confirmation is older than 15 minutes or is in the future.'; return 1; }
}

public_names() {
    "$PHP_BIN" -r '$m=json_decode(base64_decode($argv[1],true),true,512,JSON_THROW_ON_ERROR); foreach($m["public_files"] as $p) echo $p,"\n";' "$METADATA_B64"
}

validate_public_name() {
    local name=$1
    [[ $name =~ ^[A-Za-z0-9_./+-]+$ && $name != *'..'* ]] || { die 'Unsafe public asset name.'; return 1; }
    [[ $name == favicon.ico || $name == robots.txt || $name == images/* ]] || { die 'Public asset is outside the static allowlist.'; return 1; }
    [[ $(realpath -m -- "$WEB/$name") == "$WEB/$name" ]] || { die 'Public asset resolves through a symlink.'; return 1; }
    [[ ! -L $WEB/$name ]] || { die 'Public asset is a symlink.'; return 1; }
}

cache_release() {
    # No cache:clear/optimize:clear: the default cache store may be the production DB.
    (cd -- "$APP" && "$PHP_BIN" artisan config:clear --no-interaction \
        && "$PHP_BIN" artisan route:clear --no-interaction \
        && "$PHP_BIN" artisan view:clear --no-interaction \
        && "$PHP_BIN" artisan package:discover --no-interaction \
        && "$PHP_BIN" artisan config:cache --no-interaction \
        && "$PHP_BIN" artisan route:cache --no-interaction \
        && "$PHP_BIN" artisan view:cache --no-interaction)
}

protected_fingerprint() {
    sha256sum -- "$APP/.env" "$APP/config/midtrans.php" "$WEB/index.php" "$WEB/.htaccess" || return 1
    readlink -- "$WEB/storage/gedung"
}

recovery_capacity() {
    local bytes entries needed needed_inodes disk_bytes disk_inodes age
    [[ ${RECOVERY_ACCOUNT_FREE_BYTES:-} =~ ^[1-9][0-9]{0,14}$ && ${RECOVERY_ACCOUNT_FREE_INODES:-} =~ ^[1-9][0-9]{0,14}$ && ${RECOVERY_QUOTA_CHECKED_AT:-} =~ ^[0-9]{10}$ ]] || { die 'Recovery requires fresh account byte/inode quota confirmation.'; return 1; }
    age=$(($(date -u +%s) - RECOVERY_QUOTA_CHECKED_AT))
    [[ $age -ge 0 && $age -le 900 ]] || { die 'Recovery quota confirmation has expired.'; return 1; }
    bytes=$(du -sb -- "$BACKUP" | cut -f1)
    entries=$(find "$BACKUP" -printf '.' | wc -c)
    # Both a verified copy and displaced live files are retained.
    needed=$((2 * bytes + bytes / 4 + 67108864))
    needed_inodes=$((2 * entries + entries / 4 + 1024))
    disk_bytes=$(df -PB1 -- "$BASE" | awk 'NR==2 {print $4}')
    disk_inodes=$(df -Pi -- "$BASE" | awk 'NR==2 {print $4}')
    [[ $disk_bytes =~ ^[0-9]+$ && $disk_inodes =~ ^[0-9]+$ && $RECOVERY_ACCOUNT_FREE_BYTES -ge $needed && $disk_bytes -ge $needed && $RECOVERY_ACCOUNT_FREE_INODES -ge $needed_inodes && $disk_inodes -ge $needed_inodes ]] || { die 'Recovery capacity cannot be verified; keep the current maintenance state.'; return 1; }
}
