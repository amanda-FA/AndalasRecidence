param([string]$SofficePath='')
# Prefer a native LibreOffice executable on Windows; Word is a fallback.
$ErrorActionPreference='Stop'
$knfRoot=(Resolve-Path (Join-Path $PSScriptRoot '../../..')).Path
$knfDoc=Join-Path $knfRoot 'docs/testing/non-functional-security-performance/Laporan_Pengujian_Nonfungsional.docx'
$knfRender=Join-Path $knfRoot 'tests/NonFunctional/.local/docx-render'
New-Item -ItemType Directory -Force -Path $knfRender | Out-Null
if ($SofficePath) {
    if (-not (Test-Path -LiteralPath $SofficePath)) { throw 'Binary soffice tidak ditemukan.' }
    $env:PATH=(Split-Path -Parent $SofficePath)+';C:/Users/Meldian/.cache/codex-runtimes/codex-primary-runtime/dependencies/native/poppler/Library/bin;'+$env:PATH
    $knfPython='C:/Users/Meldian/.cache/codex-runtimes/codex-primary-runtime/dependencies/python/python.exe'
    $knfRenderer='C:/Users/Meldian/.codex/plugins/cache/openai-primary-runtime/documents/26.1205.10035/skills/documents/render_docx.py'
    $ErrorActionPreference='Continue'
    & $knfPython $knfRenderer $knfDoc --output_dir $knfRender --emit_pdf
    exit $LASTEXITCODE
}
if (Get-Process WINWORD -ErrorAction SilentlyContinue) { throw 'Word sedang terbuka. Renderer tidak mengambil alih sesi dokumen pengguna.' }
$knfWord=$null;$knfDocument=$null
try {
    $knfWord=New-Object -ComObject Word.Application
    $knfWord.Visible=$false;$knfWord.DisplayAlerts=0
    $knfDocument=$knfWord.Documents.Open($knfDoc,$false,$true)
    $knfPdf=Join-Path $knfRender 'report.pdf'
    $knfDocument.ExportAsFixedFormat($knfPdf,17)
    $knfPages=$knfDocument.ComputeStatistics(2)
    @{renderer='Microsoft Word native ExportAsFixedFormat';word_version=$knfWord.Version;pages=$knfPages;opened_read_only=$true;pdf=$knfPdf} | ConvertTo-Json | Set-Content (Join-Path $knfRender 'render-metadata.json')
    Write-Output ('Rendered Word report: '+$knfPages+' pages.')
} finally {
    if ($knfDocument) {$knfDocument.Close(0);[void][Runtime.InteropServices.Marshal]::ReleaseComObject($knfDocument)}
    if ($knfWord) {$knfWord.Quit(0);[void][Runtime.InteropServices.Marshal]::ReleaseComObject($knfWord)}
}
