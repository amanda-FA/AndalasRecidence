<!DOCTYPE html><html lang="id"><head><meta charset="UTF-8"><style>
@page { margin: 22mm 20mm 24mm; } body { font-family: 'Times New Roman', serif; font-size: 12pt; line-height: 1.5; color: #111; } .kop { position:relative; text-align:center; border-bottom: 3px double #111; padding:0 0 10px 80px; } .kop img { position:absolute; left:0; top:0; width:62px; } .kop h1 { font-size:19pt; margin:0; } .kop h2 { font-size:17pt; margin:0; } .kop p { font-size:10pt; margin:0; text-align:center; } .title { text-align:center; margin:28px 0; } .title h3 { text-decoration:underline; margin:0; text-transform:uppercase; font-size:14pt; } p { text-align:justify; } table { width:100%; border-collapse:collapse; margin:20px 0; } td { padding:4px 0; vertical-align:top; } .label { width:190px; } .signature { margin:35px 0 0 53%; } .signature p { text-align:left; } .signer { margin-top:75px; text-decoration:underline; font-weight:bold; } footer { position:fixed; bottom:-12mm; font-size:9pt; color:#666; } .sandbox { color:#a11; border:1px solid #a11; padding:8px; text-align:center; font-size:10pt; }
</style>
@if ($preview ?? false) @include('partials.letter-preview-style') @endif
</head><body>
@if ($preview ?? false)
    @include('partials.letter-preview-toolbar')
    <div class="letter-preview-scroll"><main class="letter-sheet">
@endif
<header class="kop"><img src="data:image/jpeg;base64,{{ base64_encode(file_get_contents(resource_path('images/logo-unand-print.jpg'))) }}" alt="Logo Universitas Andalas"><h1>UNIVERSITAS ANDALAS</h1><h2>ANDALAS RESIDENCE</h2><p>Gedung Asrama Roesma/M. Syaff, Limau Manis, Padang</p><p>Email: andalasresidence@unand.ac.id</p></header>
<div class="title"><h3>{{ $documentTitle }}</h3><div>Nomor: {{ $letter->nomor_surat }}</div></div>
@if($data['sandbox'])<p class="sandbox">Dokumen pengujian Sandbox. Pelunasan yang digunakan merupakan simulasi.</p>@endif
<p>Pengelola Andalas Residence menerangkan bahwa penghuni berikut telah menyelesaikan proses check-out hunian, pemeriksaan kamar oleh General Officer, serta verifikasi akhir oleh Fasilitator.</p>
<table>@foreach (['Nama' => $data['nama'], 'NIM / Nomor Identitas' => $data['nomor_identitas'], 'Kategori Client' => $data['kategori'], 'Gedung' => $data['gedung'], 'Kamar / Bed' => $data['kamar'].($data['bed'] ? ' / Bed '.chr(64+$data['bed']) : ''), 'Tanggal Masuk' => $data['tanggal_masuk'], 'Tanggal Check-out' => $data['tanggal_keluar']] as $label => $value)<tr><td class="label">{{ $label }}</td><td style="width:16px">:</td><td>{{ $value ?: '-' }}</td></tr>@endforeach</table>
<p>{{ $isBebas ? 'Berdasarkan hasil pemeriksaan serta pemenuhan persyaratan pembayaran atau pembiayaan kategori Maba Lokal KIP-K, penghuni tersebut dinyatakan bebas dari kewajiban administrasi hunian untuk masa tinggal yang tercantum di atas.' : 'Status penempatan penghuni telah dinonaktifkan dan bed telah dilepas dari penempatan yang bersangkutan. Ketersediaan kamar mengikuti hasil pemeriksaan fasilitas dan kapasitas hunian.' }}</p>
<p>Demikian surat keterangan ini diterbitkan untuk dipergunakan sebagaimana mestinya.</p>
<div class="signature"><p>Padang, {{ $letter->tanggal_terbit->locale('id')->translatedFormat('d F Y') }}<br>Fasilitator Andalas Residence</p><p class="signer">{{ $data['petugas'] ?: 'Pengelola Andalas Residence' }}</p></div>
<footer>Dokumen diterbitkan otomatis dari hasil verifikasi check-out. Nomor pengajuan: {{ $letter->id_pengajuan }}.</footer>
@if ($preview ?? false) </main></div> @endif
</body></html>
