<x-app-layout>
    <div class="py-8 max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
        <div class="bg-white rounded-2xl border border-slate-200 p-6 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <div>
                <div class="text-xs font-bold uppercase tracking-wider text-teal-800">Pengaturan Pembayaran SaaS</div>
                <h1 class="font-outfit text-2xl font-bold text-slate-900 mt-1">Rekening Manual & Modul Xendit VetMu</h1>
            </div>
            <div class="flex flex-wrap gap-2">
                <a href="{{ route('admin.settings', ['tab' => 'vetmu']) }}" class="button-secondary text-xs min-h-[40px]">Buka di /settings</a>
                <a href="{{ route('admin.vetmu.index') }}" class="button-secondary text-xs min-h-[40px]">Kembali ke Klinik</a>
            </div>
        </div>

        @if(session('success'))
            <div class="p-4 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-950 text-xs sm:text-sm font-medium">{{ session('success') }}</div>
        @endif

        <form method="POST" action="{{ route('admin.vetmu.settings.update') }}" class="bg-white rounded-2xl border border-slate-200 p-6 space-y-6">
            @csrf
            @method('PUT')

            @include('admin.vetmu.partials._payment-settings-fields', ['keys' => $keys])

            <div class="flex justify-end">
                <button type="submit" class="button-primary min-h-[44px] text-sm">Simpan Konfigurasi Pembayaran</button>
            </div>
        </form>
    </div>
</x-app-layout>
