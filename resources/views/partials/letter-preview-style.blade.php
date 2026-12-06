<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>{{ $documentTitle }} - Andalas Residence</title>
<style>
    html { background: #f3f4f6; }
    body { margin: 0; padding: 24px; }
    .letter-preview-toolbar { box-sizing: border-box; max-width: 210mm; margin: 0 auto 24px; padding: 16px 20px; display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 16px; border: 1px solid #e5e7eb; border-radius: 12px; background: white; font: 14px/1.5 Arial, sans-serif; box-shadow: 0 2px 6px #1118270d; }
    .letter-preview-toolbar h2 { margin: 0; font-size: 15px; }
    .letter-preview-toolbar p { margin: 4px 0 0; color: #6b7280; text-align: left; font-size: 12px; }
    .letter-preview-actions { display: flex; flex-wrap: wrap; gap: 8px; }
    .letter-preview-actions a, .letter-preview-actions button { border: 0; padding: 10px 14px; border-radius: 8px; background: #f3f4f6; color: #374151; font: 600 12px Arial, sans-serif; text-decoration: none; cursor: pointer; }
    .letter-preview-actions .letter-print { background: #4f46e5; color: white; }
    .letter-preview-scroll { overflow-x: auto; padding-bottom: 8px; }
    .letter-sheet { position: relative; box-sizing: border-box; width: 210mm; min-height: 297mm; margin: 0 auto; padding: 18mm 25mm 18mm 20mm; background: white; border: 1px solid #e5e7eb; box-shadow: 0 4px 16px #11182714; }
    .letter-sheet > .logo { top: 18mm; left: 20mm; }
    .letter-sheet footer, .letter-sheet .sandbox-footer { position: static; margin-top: 24px; }
    @media (max-width: 640px) { body { padding: 12px; } }
    @media print {
        html, body { background: white; }
        body { padding: 0; margin: 0; }
        .letter-preview-toolbar { display: none !important; }
        .letter-preview-scroll { overflow: visible; padding: 0; }
        .letter-sheet { width: auto; min-height: 0; margin: 0; padding: 0; border: 0; box-shadow: none; }
        .letter-sheet > .logo { top: 0; left: 0; }
    }
</style>
