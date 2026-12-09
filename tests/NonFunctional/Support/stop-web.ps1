$ErrorActionPreference = 'Stop'
$knfRepo = (Resolve-Path (Join-Path $PSScriptRoot '../../..')).Path
$knfMeta = Join-Path $knfRepo 'tests/NonFunctional/.local/web-server.json'
if (-not (Test-Path -LiteralPath $knfMeta)) { exit 0 }
$knfInfo = Get-Content -Raw -LiteralPath $knfMeta | ConvertFrom-Json
$knfProcess = Get-CimInstance Win32_Process -Filter ('ProcessId = '+[int]$knfInfo.pid)
if (-not $knfProcess) { Write-Output 'Server KNF sudah berhenti.'; exit 0 }
if ($knfProcess.Name -ne 'php.exe' -or -not $knfProcess.CommandLine.Contains([string]$knfInfo.router) -or -not $knfProcess.CommandLine.Contains('127.0.0.1:8766')) { throw 'PID tidak cocok dengan server KNF. Tidak ada proses dihentikan.' }
Stop-Process -Id ([int]$knfInfo.pid)
Write-Output 'Server web KNF dihentikan.'
