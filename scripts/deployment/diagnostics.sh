#!/usr/bin/env bash
# Read-only observations. /proc is read by Bash, not PHP (/proc may be outside
# the hosting PHP open_basedir). Only numeric/allowlisted fields enter the pipe.

diagnostic_processes() {
    local base=$1 proc pid uid owner statline fields command_arg release fd_target line
    local boot=0 hz=0 complete=1 count=0 lock_open lock_held tool tools=1
    for tool in bash php flock timeout nohup rsync curl realpath sha256sum cp mv find du df date stat readlink getconf sort xargs grep wc cut cmp dirname mkdir rm awk; do
        command -v "$tool" >/dev/null || tools=0
    done
    timeout --version 2>/dev/null | grep -q 'GNU coreutils' || tools=0
    flock --help 2>/dev/null | grep -q -- '--conflict-exit-code' || tools=0
    printf 'tools\t%s\n' "$tools"
    owner=$(id -u) || { printf 'complete\t0\n'; return; }
    hz=$(getconf CLK_TCK 2>/dev/null) || hz=0
    if [[ -r /proc/stat ]]; then
        while read -r line fields; do
            if [[ $line == btime ]]; then boot=$fields; break; fi
        done < /proc/stat
    fi
    [[ $boot =~ ^[0-9]+$ && $hz =~ ^[1-9][0-9]*$ ]] || complete=0
    printf 'clock\t%s\t%s\n' "$boot" "$hz"
    [[ -d /proc/self && -r /proc/self/stat ]] || complete=0
    for proc in /proc/[0-9]*; do
        [[ -d $proc ]] || continue
        count=$((count + 1))
        if ((count > 8192)); then complete=0; break; fi
        pid=${proc##*/}
        uid=$(stat -Lc %u -- "$proc" 2>/dev/null) || { [[ ! -d $proc ]] || complete=0; continue; }
        [[ $uid == "$owner" ]] || continue
        if ! { IFS= read -r statline < "$proc/stat"; } 2>/dev/null; then
            [[ ! -d $proc ]] || complete=0
            continue
        fi
        statline=${statline##*) }
        read -r -a fields <<< "$statline"
        if [[ ! ${fields[1]:-} =~ ^[0-9]+$ || ! ${fields[19]:-} =~ ^[0-9]+$ || ! ${fields[0]:-} =~ ^[A-Za-z]$ ]]; then complete=0; continue; fi
        release=-
        if [[ -r $proc/cmdline ]]; then
            while IFS= read -r -d '' command_arg; do
                if [[ $command_arg == "$base/.delivery/staging/"*/control/deploy.sh || $command_arg == "$base/.delivery/recovery-control/"*/deploy.sh ]]; then
                    command_arg=${command_arg#"$base/.delivery/"}
                    command_arg=${command_arg#*/}
                    command_arg=${command_arg%%/*}
                    if [[ $command_arg =~ ^[a-f0-9]{40}-[0-9]+-[0-9]+$ ]]; then release=$command_arg; fi
                fi
            done < "$proc/cmdline"
        elif [[ -d $proc && ${fields[0]} != Z ]]; then complete=0; fi
        lock_open=0; lock_held=0
        fd_target=$(readlink -- "$proc/fd/9" 2>/dev/null) || fd_target=''
        if [[ $fd_target == "$base/.delivery/deploy.lock" || $fd_target == "$base/.delivery/deploy.lock (deleted)" ]]; then
            lock_open=1
            if [[ $fd_target == *' (deleted)' ]]; then lock_held=deleted; fi
            if [[ -r $proc/fdinfo/9 ]]; then
                while IFS= read -r line; do
                    if [[ $line == lock:*FLOCK* && $lock_held != deleted ]]; then lock_held=1; fi
                done < "$proc/fdinfo/9"
            else complete=0; fi
        fi
        printf 'process\t%s\t%s\t%s\t%s\t%s\t%s\t%s\n' "$pid" "${fields[1]}" "${fields[19]}" "${fields[0]}" "$release" "$lock_open" "$lock_held"
    done
    printf 'complete\t%s\n' "$complete"
}

diagnose_server() {
    local base=$1 exclude=${2:-} owner=${3:-0} purpose=${4:-observe} target=${5:-}
    local encoded status http
    [[ $purpose == observe || $purpose == guard || $purpose == recover || $purpose == recover_guard ]] || return 1
    if [[ $purpose == guard || $purpose == recover_guard ]]; then
        [[ ${LOCK_HELD:-false} == true && $owner == "$$" ]] || { die 'The previous-release guard requires the acquired deployment lock.'; return 1; }
    fi
    [[ $base == /home/u977213750/domains/andalasresidence.hannahguesthouse.id && ! -L $base && $(realpath -e -- "$base") == "$base" ]] || { die 'Unexpected diagnostic root.'; return 1; }
    encoded=${DELIVERY_DIAGNOSTICS_PHP:-}
    if [[ -z $encoded ]]; then encoded=$(base64 -w0 -- "$SCRIPT_DIR/diagnostics.php") || return 1; fi
    http=$(curl --silent --output /dev/null --write-out '%{http_code}' --connect-timeout 10 --max-time 15 --proto '=https' --tlsv1.2 "$SITE_URL/up") || http=000
    if diagnostic_processes "$base" | "$PHP_BIN" -d display_errors=0 -d log_errors=0 -r \
        'eval("?>".base64_decode($argv[1],true));' "$encoded" "$base" "$exclude" "$owner" "$purpose" "$target" "$http"; then
        status=0
    else status=$?; fi
    return "$status"
}

previous_release_guard() {
    diagnose_server "$BASE" "${STAGE##*/}" "$$" guard
}
