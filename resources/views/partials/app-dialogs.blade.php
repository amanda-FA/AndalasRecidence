<dialog id="app-message-dialog" class="app-dialog rounded-2xl bg-white text-on-surface shadow-2xl" aria-labelledby="app-message-title" aria-describedby="app-message-text">
    <div class="p-7 sm:p-9 flex flex-col items-center text-center gap-5">
        <span id="app-message-icon" class="app-confirm-symbol" aria-hidden="true">!</span>
        <h2 id="app-message-title" class="font-headline-sm text-headline-sm text-primary">Konfirmasi Keluar</h2>
        <p id="app-message-text" class="text-body-md text-on-surface-variant whitespace-pre-line">Apakah Anda yakin ingin keluar?</p>
        <div class="flex flex-wrap justify-center gap-3 mt-2">
            <button type="button" id="app-message-cancel" class="rounded-xl bg-surface-container-low text-on-surface-variant px-6 py-3 font-semibold cursor-pointer">Batal</button>
            <button type="button" id="app-message-confirm" class="rounded-xl bg-secondary text-on-secondary px-6 py-3 font-semibold cursor-pointer">Ya, Keluar</button>
        </div>
    </div>
</dialog>
<form id="logout-form" action="{{ route('logout') }}" method="POST" hidden>@csrf</form>
