param([ValidateSet('all','KNF02','KNF04','KNF07','KNF08')][string]$Suite='all')
$ErrorActionPreference = 'Continue'
$knfRepo = (Resolve-Path (Join-Path $PSScriptRoot '../../..')).Path
Set-Location -LiteralPath $knfRepo
$knfDocs = 'docs/testing/non-functional-security-performance'
$knfExit = 0
if ($Suite -ne 'KNF07') {
    $knfArguments = @('vendor/bin/phpunit','-c','phpunit.non-functional.xml')
    if ($Suite -ne 'all') { $knfArguments += @('--testsuite',$Suite,'--log-junit',($knfDocs+'/'+$Suite+'-junit.xml')) }
    else { $knfArguments += @('--log-junit',($knfDocs+'/backend-junit.xml')) }
    & php @knfArguments *> 'tests/NonFunctional/.local/backend-initial.txt'
    $knfExit = [Math]::Max($knfExit,$LASTEXITCODE)
    Get-Content 'tests/NonFunctional/.local/backend-initial.txt' -Tail 22
}
if ($Suite -in @('all','KNF07')) {
    & php 'tests/NonFunctional/KNF07_BrowserCompatibility/seed.php'
    if ($LASTEXITCODE -ne 0) { exit $LASTEXITCODE }
    & (Join-Path $PSScriptRoot 'start-web.ps1')
    if (-not $?) { exit 2 }
    & node 'tests/NonFunctional/KNF07_BrowserCompatibility/node_modules/@playwright/test/cli.js' test '--config=tests/NonFunctional/KNF07_BrowserCompatibility/playwright.config.cjs' *> ($knfDocs+'/KNF07_BrowserCompatibility/logs/final-terminal.txt')
    $knfExit = [Math]::Max($knfExit,$LASTEXITCODE)
    & php 'tests/NonFunctional/KNF07_BrowserCompatibility/audit.php'
}
& php 'tests/NonFunctional/Support/verify-main.php'
Write-Output 'Eksekusi selesai. Exit code 1 dapat menunjukkan temuan FAIL, bukan kerusakan runner. Periksa log.'
exit $knfExit
