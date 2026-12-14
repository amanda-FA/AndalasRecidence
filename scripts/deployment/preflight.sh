#!/usr/bin/env bash
# PHP/streamed Bash fragments are deliberately single-quoted, not expanded here.
# shellcheck disable=SC2016
# Functions only: sourcing this file never performs a deployment.

preflight() {
    init_paths "$1" "$2" "$3"
    METADATA_B64=$4
    ACCOUNT_FREE_BYTES=$5
    ACCOUNT_QUOTA_CHECKED_AT=$6
    WEB_PHP_VERSION=$7
    ACCOUNT_FREE_INODES=$8
    CHECK_SESSION_PAGES=${9:-false}
    [[ $CHECK_SESSION_PAGES == true || $CHECK_SESSION_PAGES == false ]] || { die 'Invalid optional HTTP session-check flag.'; return 1; }
    select_php "$WEB_PHP_VERSION"
    local command unit backup_bytes=0 stage_bytes margin required disk_bytes size name
    local backup_entries=0 stage_entries entries inode_margin required_inodes disk_inodes fs_required fs_inodes public_list
    for command in bash realpath rsync sha256sum cp mv diff cmp find sort xargs wc cut grep date stat du df flock curl base64 nohup timeout mktemp sleep awk cat readlink chmod dirname mkdir rm; do
        command -v "$command" >/dev/null || { die "Required server tool unavailable: $command"; return 1; }
    done
    [[ $WEB_PHP_VERSION == 8.2 || $WEB_PHP_VERSION == 8.3 ]] || { die 'Confirm the website PHP version in workflow inputs.'; return 1; }
    timeout --version | grep -q 'GNU coreutils' || { die 'GNU timeout is required for the detached worker deadline.'; return 1; }
    flock --help | grep -q -- '--conflict-exit-code' || { die 'flock must support --conflict-exit-code for safe lock diagnostics.'; return 1; }
    check_layout
    check_quota_attestation
    "$PHP_BIN" "$COMPOSER_BIN" --version | grep -q 'Composer version 2\.' || { die 'Composer 2 PHP entrypoint could not be verified.'; return 1; }
    (cd -- "$APP" && "$PHP_BIN" "$COMPOSER_BIN" --no-plugins check-platform-reqs --no-dev)
    read_only_probe inspect
    for unit in "${UNITS[@]}"; do
        size=$(du -sb -- "$APP/$unit" | cut -f1)
        backup_bytes=$((backup_bytes + size))
        entries=$(find "$APP/$unit" -printf '.' | wc -c)
        backup_entries=$((backup_entries + entries))
    done
    size=$(du -sb -- "$WEB/build" | cut -f1)
    backup_bytes=$((backup_bytes + size))
    entries=$(find "$WEB/build" -printf '.' | wc -c)
    backup_entries=$((backup_entries + entries))
    # Shared-hosting shells may not expose /dev/fd for process substitution.
    # Capture first so a failed producer blocks delivery instead of being lost.
    public_list=$(
        public_names || exit 1
        if [[ -f $STATE/public-files.lst ]]; then cat -- "$STATE/public-files.lst" || exit 1; fi
    ) || { die 'Could not read the public asset inventory.'; return 1; }
    public_list=$(printf '%s\n' "$public_list" | sort -u) || { die 'Could not sort the public asset inventory.'; return 1; }
    while IFS= read -r name; do
        [[ -n $name ]] || continue
        validate_public_name "$name"
        if [[ -e $WEB/$name ]]; then
            [[ -f $WEB/$name ]] || { die 'Static public target is not a regular file.'; return 1; }
            size=$(stat -c %s -- "$WEB/$name")
            backup_bytes=$((backup_bytes + size))
            backup_entries=$((backup_entries + 1))
        fi
    done <<< "$public_list"
    stage_bytes=$("$PHP_BIN" -r '$m=json_decode(base64_decode($argv[1],true),true,512,JSON_THROW_ON_ERROR);echo $m["bytes"];' "$METADATA_B64")
    [[ $stage_bytes =~ ^[1-9][0-9]+$ ]] || { die 'Invalid staging size.'; return 1; }
    margin=$(((stage_bytes + backup_bytes) / 4 + 67108864))
    local database_reserve=0
    if "$PHP_BIN" -r '$m=json_decode(base64_decode($argv[1],true),true);exit(isset($m["database_plan"])?0:1);' "$METADATA_B64"; then
        database_reserve=$(read_only_probe estimate) || return 1
        [[ $database_reserve =~ ^[0-9]+$ ]] || { die 'Database backup reserve unknown.'; return 1; }
    fi
    # Reserve an additional full recovery copy; rollback must not run out of room.
    required=$((stage_bytes + 2 * backup_bytes + margin + 2 * database_reserve))
    stage_entries=$("$PHP_BIN" -r '$m=json_decode(base64_decode($argv[1],true),true,512,JSON_THROW_ON_ERROR);echo $m["entries"];' "$METADATA_B64")
    [[ $stage_entries =~ ^[1-9][0-9]*$ ]] || { die 'Invalid staging inode estimate.'; return 1; }
    inode_margin=$(((stage_entries + backup_entries) / 4 + 1024))
    required_inodes=$((stage_entries + 2 * backup_entries + inode_margin))
    fs_required=$required
    fs_inodes=$required_inodes
    if [[ -d $STAGE ]]; then
        fs_required=$((required - stage_bytes))
        fs_inodes=$((required_inodes - stage_entries))
    fi
    disk_bytes=$(df -PB1 -- "$BASE" | awk 'NR==2 {print $4}')
    disk_inodes=$(df -Pi -- "$BASE" | awk 'NR==2 {print $4}')
    [[ $disk_bytes =~ ^[0-9]+$ && $ACCOUNT_FREE_BYTES -ge $required && $disk_bytes -ge $fs_required ]] || { die 'Verified account quota or filesystem space is insufficient.'; return 1; }
    [[ $disk_inodes =~ ^[0-9]+$ && $ACCOUNT_FREE_INODES -ge $required_inodes && $disk_inodes -ge $fs_inodes ]] || { die 'Verified account inode quota or filesystem inodes are insufficient.'; return 1; }
    printf 'Backup estimate: %s bytes; staging: %s bytes; required with safety margin: %s bytes.\n' "$backup_bytes" "$stage_bytes" "$required"
    printf 'Required free inodes, including backup/recovery and margin: %s.\n' "$required_inodes"
    printf '%s\n' 'Protected: production environment/key, Git metadata, all persistent storage, custom public entrypoint/configuration and storage symlinks.'
    printf '%s\n' 'Read-only preflight passed. No migration or production cache command was executed.'
}
