$ErrorActionPreference = 'Stop'
$knfRepo = (Resolve-Path (Join-Path $PSScriptRoot '../../..')).Path
if (Get-NetTCPConnection -State Listen -LocalPort 8766 -ErrorAction SilentlyContinue) {
    $knfHealth = Invoke-RestMethod 'http://127.0.0.1:8766/__knf/health'
    if ($knfHealth.environment -ne 'testing' -or $knfHealth.database.db -ne 'andalas_residence_knf_testing' -or $knfHealth.database.port -ne 33081) { throw 'Port 8766 bukan server KNF yang terverifikasi.' }
    Write-Output 'Server KNF terverifikasi sudah aktif.'
    exit 0
}
$knfRouter = Join-Path $knfRepo 'tests/NonFunctional/KNF07_BrowserCompatibility/router.php'
$knfServer = Start-Process -FilePath (Get-Command php).Source -ArgumentList @('-S','127.0.0.1:8766','-t',('"'+(Join-Path $knfRepo 'public')+'"'),('"'+$knfRouter+'"')) -WorkingDirectory $knfRepo -WindowStyle Hidden -PassThru -RedirectStandardOutput (Join-Path $knfRepo 'tests/NonFunctional/.local/web-stdout.txt') -RedirectStandardError (Join-Path $knfRepo 'tests/NonFunctional/.local/web-stderr.txt')
@{pid=$knfServer.Id; port=8766; router=$knfRouter} | ConvertTo-Json | Set-Content (Join-Path $knfRepo 'tests/NonFunctional/.local/web-server.json')
Write-Output 'Server KNF dimulai pada http://127.0.0.1:8766.'
