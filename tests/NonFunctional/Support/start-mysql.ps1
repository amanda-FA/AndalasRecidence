param([string]$MySqlBin = 'C:/Program Files/MySQL/MySQL Server 8.0/bin')
$ErrorActionPreference = 'Stop'
$knfRepo = (Resolve-Path (Join-Path $PSScriptRoot '../../..')).Path
$knfLocal = Join-Path $knfRepo 'tests/NonFunctional/.local'
New-Item -ItemType Directory -Force -Path $knfLocal | Out-Null
$knfMetadata = Join-Path $knfLocal 'mysql-server.json'
if (Get-NetTCPConnection -State Listen -LocalPort 33081 -ErrorAction SilentlyContinue) {
    if (-not (Test-Path -LiteralPath $knfMetadata)) { throw 'Port 33081 digunakan proses yang belum dikenali. Tidak ada perubahan dilakukan.' }
    Write-Output 'Port testing sudah aktif. prepare.php akan memverifikasi identitas MySQL sebelum operasi tulis.'
    exit 0
}
if (Test-Path -LiteralPath $knfMetadata) {
    $knfData = (Get-Content -Raw -LiteralPath $knfMetadata | ConvertFrom-Json).datadir
} else {
    $knfData = Join-Path ([System.IO.Path]::GetTempPath()) ('andalas-knf-mysql-'+[guid]::NewGuid().ToString('N').Substring(0,12))
}
$knfResolved = [System.IO.Path]::GetFullPath($knfData)
$knfTempRoot = [System.IO.Path]::GetFullPath([System.IO.Path]::GetTempPath())
if (-not $knfResolved.StartsWith($knfTempRoot, [System.StringComparison]::OrdinalIgnoreCase) -or (Split-Path $knfResolved -Leaf) -notlike 'andalas-knf-mysql-*') { throw 'Datadir bukan direktori khusus KNF di TEMP.' }
$knfExecutable = Join-Path $MySqlBin 'mysqld.exe'
if (-not (Test-Path -LiteralPath $knfExecutable)) { throw 'Binary Oracle MySQL tidak ditemukan. Sesuaikan -MySqlBin.' }
New-Item -ItemType Directory -Force -Path $knfResolved | Out-Null
if (-not (Test-Path -LiteralPath (Join-Path $knfResolved 'mysql'))) {
    & $knfExecutable --no-defaults --initialize-insecure ('--basedir='+[System.IO.Path]::GetDirectoryName($MySqlBin)) ('--datadir='+$knfResolved)
    if ($LASTEXITCODE -ne 0) { throw 'Inisialisasi MySQL KNF gagal.' }
}
$knfArgs = @('--no-defaults','--port=33081','--bind-address=127.0.0.1','--mysqlx=0',('--datadir="'+$knfResolved+'"'),'--innodb-buffer-pool-size=128M',('--log-error="'+(Join-Path $knfResolved 'server-error.log')+'"'))
$knfProcess = Start-Process -FilePath $knfExecutable -ArgumentList $knfArgs -PassThru -WindowStyle Hidden
@{pid=$knfProcess.Id; datadir=$knfResolved; port=33081} | ConvertTo-Json | Set-Content -LiteralPath $knfMetadata
Write-Output 'Instance MySQL KNF dimulai pada loopback:33081. Jalankan prepare.php setelah server siap.'
