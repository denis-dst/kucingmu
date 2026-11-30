@php
    $returnTo = $returnTo ?? '';
@endphp

<div class="space-y-6">
    @foreach($plans as $plan)
        <form method="POST" action="{{ route('admin.vetmu.plans.update', $plan) }}" class="bg-white rounded-2xl border border-slate-200 p-6 space-y-5">
            @csrf
            @method('PUT')
            @if($returnTo !== '')
                <input type="hidden" name="return_to" value="{{ $returnTo }}">
            @endif

            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pb-4 border-b border-slate-100">
                <div>
                    <div class="flex items-center gap-2 flex-wrap">
                        <h3 class="font-outfit text-lg font-bold text-slate-900">{{ $plan->name }}</h3>
                        <span class="px-2 py-0.5 rounded bg-slate-100 text-slate-700 font-mono text-[11px]">{{ $plan->code }}</span>
                        <span class="px-2 py-0.5 rounded bg-teal-50 text-teal-800 text-[11px] font-bold">{{ $plan->clinics_count }} klinik</span>
                    </div>
                </div>
                <div class="flex flex-wrap items-center gap-4 text-xs text-slate-700">
                    <label class="flex items-center gap-1.5 cursor-pointer">
                        <input type="checkbox" name="is_trial" value="1" {{ $plan->is_trial ? 'checked' : '' }} class="rounded text-teal-700">
                        <span>Paket Free Trial</span>
                    </label>
                    <label class="flex items-center gap-1.5 cursor-pointer">
                        <input type="checkbox" name="is_featured" value="1" {{ $plan->is_featured ? 'checked' : '' }} class="rounded text-teal-700">
                        <span>Sorot Rekomendasi</span>
                    </label>
                    <label class="flex items-center gap-1.5 cursor-pointer">
                        <input type="checkbox" name="is_active" value="1" {{ $plan->is_active ? 'checked' : '' }} class="rounded text-teal-700">
                        <span>Aktif</span>
                    </label>
                </div>
            </div>

            <div class="grid sm:grid-cols-2 lg:grid-cols-6 gap-4">
                <div class="lg:col-span-2">
                    <label class="form-label">Nama Paket</label>
                    <input type="text" name="name" value="{{ $plan->name }}" required class="form-input text-xs">
                </div>
                <div>
                    <label class="form-label">Harga (Rp)</label>
                    <input type="number" step="1000" min="0" name="price" value="{{ (int) $plan->price }}" required class="form-input text-xs">
                </div>
                <div>
                    <label class="form-label">Durasi (Hari)</label>
                    <input type="number" min="1" name="duration_days" value="{{ $plan->duration_days }}" required class="form-input text-xs">
                </div>
                <div>
                    <label class="form-label">Maks. Dokter</label>
                    <input type="number" min="1" name="max_doctors" value="{{ $plan->max_doctors }}" placeholder="Kosong = Bebas" class="form-input text-xs">
                </div>
                <div>
                    <label class="form-label">Maks. Farmasi</label>
                    <input type="number" min="1" name="max_pharmacists" value="{{ $plan->max_pharmacists }}" placeholder="Kosong = Bebas" class="form-input text-xs">
                </div>
            </div>

            <div class="grid sm:grid-cols-3 gap-4">
                <div class="sm:col-span-2">
                    <label class="form-label">Deskripsi Paket</label>
                    <input type="text" name="description" value="{{ $plan->description }}" class="form-input text-xs">
                </div>
                <div>
                    <label class="form-label">Batas SOAP / Bulan (Opsional)</label>
                    <input type="number" min="1" name="max_records_per_month" value="{{ $plan->max_records_per_month }}" placeholder="Kosong = Tanpa batas" class="form-input text-xs">
                </div>
            </div>

            <div class="p-4 rounded-xl bg-slate-50 border border-slate-200 space-y-3">
                <div class="text-xs font-bold uppercase tracking-wider text-slate-700">Hak Fitur Paket Ini</div>
                <div class="grid sm:grid-cols-2 lg:grid-cols-4 gap-3">
                    @foreach($featureDefinitions as $fKey => $fMeta)
                        <label class="flex items-start gap-2 p-2.5 rounded-lg bg-white border border-slate-200 cursor-pointer text-xs">
                            <input type="checkbox" name="features[{{ $fKey }}]" value="1" {{ $plan->hasFeature($fKey) ? 'checked' : '' }} class="mt-0.5 rounded text-teal-700">
                            <div>
                                <div class="font-bold text-slate-900">{{ $fMeta['label'] }}</div>
                                <div class="text-[11px] text-slate-600 mt-0.5">{{ $fMeta['desc'] }}</div>
                            </div>
                        </label>
                    @endforeach
                </div>
            </div>

            <div class="flex justify-end">
                <button type="submit" class="button-primary text-xs min-h-[42px]">Simpan Pengaturan {{ $plan->name }}</button>
            </div>
        </form>
    @endforeach

    <!-- Tambah Paket Baru -->
    <form method="POST" action="{{ route('admin.vetmu.plans.store') }}" class="bg-white rounded-2xl border border-slate-200 p-6 space-y-5">
        @csrf
        @if($returnTo !== '')
            <input type="hidden" name="return_to" value="{{ $returnTo }}">
        @endif

        <div>
            <h3 class="font-outfit text-lg font-bold text-slate-900">+ Tambah Varian Paket Baru</h3>
            <p class="text-xs text-slate-600">Buat paket tambahan (misalnya Klinik Multi-Cabang atau Praktik Mandiri Hemat).</p>
        </div>
        <div class="grid sm:grid-cols-2 lg:grid-cols-6 gap-4">
            <div>
                <label class="form-label">Kode Unik *</label>
                <input type="text" name="code" required placeholder="klinik-pro" class="form-input text-xs">
            </div>
            <div class="lg:col-span-2">
                <label class="form-label">Nama Paket *</label>
                <input type="text" name="name" required placeholder="VetMu Klinik Pro" class="form-input text-xs">
            </div>
            <div>
                <label class="form-label">Harga (Rp) *</label>
                <input type="number" name="price" min="0" value="499000" required class="form-input text-xs">
            </div>
            <div>
                <label class="form-label">Durasi (Hari) *</label>
                <input type="number" name="duration_days" min="1" value="30" required class="form-input text-xs">
            </div>
            <div>
                <label class="form-label">Urutan Tampil</label>
                <input type="number" name="sort_order" min="0" value="10" class="form-input text-xs">
            </div>
        </div>
        <div class="grid sm:grid-cols-3 gap-4">
            <div>
                <label class="form-label">Maks. Dokter</label>
                <input type="number" name="max_doctors" min="1" value="10" class="form-input text-xs">
            </div>
            <div>
                <label class="form-label">Maks. Farmasi</label>
                <input type="number" name="max_pharmacists" min="1" value="5" class="form-input text-xs">
            </div>
            <div>
                <label class="form-label">Deskripsi Singkat</label>
                <input type="text" name="description" class="form-input text-xs">
            </div>
        </div>
        <div class="grid sm:grid-cols-2 lg:grid-cols-4 gap-3">
            @foreach($featureDefinitions as $fKey => $fMeta)
                <label class="flex items-start gap-2 p-2.5 rounded-lg bg-slate-50 border border-slate-200 cursor-pointer text-xs">
                    <input type="checkbox" name="features[{{ $fKey }}]" value="1" checked class="mt-0.5 rounded text-teal-700">
                    <span class="font-semibold text-slate-800">{{ $fMeta['label'] }}</span>
                </label>
            @endforeach
        </div>
        <div class="flex justify-end">
            <button type="submit" class="button-primary text-xs min-h-[42px]">Tambah Paket Baru</button>
        </div>
    </form>
</div>
