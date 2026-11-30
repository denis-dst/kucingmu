<x-app-layout>
    <div class="py-8 max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
        <div class="bg-white rounded-2xl border border-slate-200 p-6 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <div>
                <div class="text-xs font-bold uppercase tracking-wider text-teal-800">Konfigurasi Paket SaaS</div>
                <h1 class="font-outfit text-2xl font-bold text-slate-900 mt-1">Atur Mode Free Trial & Paket Premium VetMu</h1>
                <p class="text-xs sm:text-sm text-slate-600 mt-1">Sesuaikan durasi, harga, kuota akun Dokter & Farmasi, serta hak fitur apa saja yang aktif untuk masing-masing paket.</p>
            </div>
            <div class="flex flex-wrap gap-2">
                <a href="{{ route('admin.settings', ['tab' => 'vetmu_plans']) }}" class="button-secondary text-xs min-h-[40px]">Buka di /settings</a>
                <a href="{{ route('admin.vetmu.index') }}" class="button-secondary text-xs min-h-[40px]">Kembali ke Daftar Klinik</a>
            </div>
        </div>

        @if(session('success'))
            <div class="p-4 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-950 text-xs sm:text-sm font-medium">{{ session('success') }}</div>
        @endif

        @include('admin.vetmu.partials._plans-manager', [
            'plans' => $plans,
            'featureDefinitions' => $featureDefinitions,
        ])
    </div>
</x-app-layout>
