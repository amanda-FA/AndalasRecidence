#!/usr/bin/env bash
# PHP/streamed Bash fragments are deliberately single-quoted, not expanded here.
# shellcheck disable=SC2016

http_ok() {
    local path=$1 attempt status
    for ((attempt=1; attempt<=3; attempt++)); do
        status=$(curl --silent --output /dev/null --write-out '%{http_code}' \
            --connect-timeout 10 --max-time 20 --proto '=https' --tlsv1.2 "$SITE_URL$path") || status=000
        if [[ $status == 200 ]]; then return 0; fi
        sleep 2
    done
    printf 'HTTP health check failed for %s (status %s).\n' "$path" "$status" >&2
    return 1
}

health_check() {
    check_layout || return 1
    read_only_probe health || return 1
    http_ok /up || return 1
    if [[ ${CHECK_SESSION_PAGES:-false} == true ]]; then
        printf '%s\n' 'Opt-in normal HTTP checks: Laravel may create/update framework sessions; no user credentials or business data are submitted.'
        http_ok / || return 1
        http_ok /login || return 1
    fi
    http_ok /build/manifest.json || return 1
    local asset
    local assets
    assets=$("$PHP_BIN" -r '$m=json_decode(file_get_contents($argv[1]),true,512,JSON_THROW_ON_ERROR);foreach(["resources/js/app.js","resources/css/app.css"] as $key) echo $m[$key]["file"],"\n";' "$WEB/build/manifest.json") || return 1
    while IFS= read -r asset; do
        [[ $asset =~ ^[A-Za-z0-9_./+-]+$ && $asset != *'..'* ]] || return 1
        http_ok "/build/$asset" || return 1
    done <<< "$assets"
    printf '%s\n' 'HTTP stateless /up/build checks, Laravel bootstrap, read-only DB and persistent paths verified.'
}
