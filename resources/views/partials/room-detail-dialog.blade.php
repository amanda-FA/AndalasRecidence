<dialog data-room-detail-dialog class="app-dialog room-detail-dialog rounded-2xl bg-white text-on-surface shadow-2xl" aria-labelledby="room-detail-dialog-title" aria-describedby="room-detail-dialog-description">
    <div class="flex flex-col max-h-[90dvh]">
        <header class="flex items-start justify-between gap-4 p-5 sm:p-7 border-b border-surface-container shrink-0">
            <div><p class="text-caption-sm uppercase tracking-widest text-secondary mb-2">Manajemen Kamar</p><h2 id="room-detail-dialog-title" class="font-headline-sm text-headline-sm text-primary">Detail Kamar</h2><p id="room-detail-dialog-description" class="text-caption-sm text-on-surface-variant mt-2">Informasi kamar, kapasitas, dan penghuni setiap bed.</p></div>
            <button type="button" data-close-room-detail aria-label="Tutup detail kamar" class="w-10 h-10 flex items-center justify-center rounded-xl bg-surface-container-low text-on-surface-variant shrink-0 cursor-pointer"><span class="material-symbols-outlined" aria-hidden="true">close</span></button>
        </header>
        <div data-room-detail-content class="p-5 sm:p-7 overflow-y-auto min-h-0"></div>
        <footer class="p-5 sm:px-7 border-t border-surface-container flex justify-end shrink-0"><button type="button" data-close-room-detail class="rounded-xl bg-secondary text-on-secondary px-6 py-3 font-label-md cursor-pointer">Tutup</button></footer>
    </div>
</dialog>
