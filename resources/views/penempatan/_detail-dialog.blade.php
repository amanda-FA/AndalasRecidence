<dialog id="placement-detail-dialog" class="app-dialog room-detail-dialog rounded-2xl bg-white text-on-surface shadow-2xl" aria-labelledby="placement-detail-title" aria-describedby="placement-detail-description">
    <div class="flex flex-col max-h-[90dvh]">
        <header class="flex items-start justify-between gap-4 p-5 sm:p-7 border-b border-surface-container shrink-0">
            <div><h2 id="placement-detail-title" class="font-headline-sm text-headline-sm text-primary">Detail Riwayat Penempatan</h2><p id="placement-detail-description" class="text-caption-sm text-on-surface-variant mt-2">Informasi hunian yang telah selesai dan surat yang tersedia.</p></div>
            <button type="button" data-close-placement-detail aria-label="Tutup detail penempatan" class="w-10 h-10 flex items-center justify-center rounded-xl bg-surface-container-low shrink-0 cursor-pointer"><span class="material-symbols-outlined" aria-hidden="true">close</span></button>
        </header>
        <div data-placement-detail-content role="status" class="p-5 sm:p-7 overflow-y-auto min-h-0"></div>
        <footer class="p-5 sm:px-7 border-t border-surface-container flex justify-end shrink-0"><button type="button" data-close-placement-detail class="rounded-xl bg-secondary text-on-secondary px-6 py-3 font-label-md cursor-pointer">Tutup</button></footer>
    </div>
</dialog>
