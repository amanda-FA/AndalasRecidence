<header class="letter-preview-toolbar">
    <div><h2>Pratinjau {{ $documentTitle }}</h2><p>Gunakan tombol cetak untuk mencetak surat atau menyimpannya sebagai PDF.</p></div>
    <div class="letter-preview-actions">
        <button type="button" onclick="window.close()">Tutup</button>
        <a href="{{ $downloadUrl }}">Download PDF</a>
        <button type="button" class="letter-print" onclick="window.print()">Cetak / Simpan PDF</button>
    </div>
</header>
