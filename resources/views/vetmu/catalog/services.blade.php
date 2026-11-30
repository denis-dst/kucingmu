<x-vetmu-layout>
    <div class="py-6 sm:py-8 max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
        <div class="bg-white rounded-2xl border border-slate-200 p-6">
            <div class="text-xs font-bold uppercase tracking-wider text-teal-800">Tarif Klinik (Khusus Owner)</div>
            <h1 class="font-outfit text-2xl font-bold text-slate-900 mt-1">Master Biaya Layanan &amp; Tindakan</h1>
            <p class="text-xs sm:text-sm text-slate-600 mt-1">Daftar layanan di sini dapat dipilih dokter saat mengisi SOAP Step 4 dan otomatis masuk ke tagihan pasien.</p>
        </div>

        <div class="grid lg:grid-cols-12 gap-6">
            @if(!$clinic->isReadOnly())
                <form method="POST" action="{{ route('vetmu.services.store') }}" class="lg:col-span-4 bg-white rounded-2xl border border-slate-200 p-6 space-y-4 h-fit">
                    @csrf
                    <h2 class="font-outfit text-lg font-bold text-slate-900">+ Tambah Layanan</h2>
                    <div>
                        <label class="form-label">Nama Layanan / Tindakan *</label>
                        <input type="text" name="name" required class="form-input text-sm" placeholder="Contoh: Konsultasi Dokter Umum">
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="form-label">Kategori *</label>
                            <select name="category" class="form-input text-xs">
                                @foreach($categories as $cKey => $cLabel)
                                    <option value="{{ $cKey }}">{{ $cLabel }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="form-label">Kode (Opsional)</label>
                            <input type="text" name="code" class="form-input text-xs" placeholder="SRV-01">
                        </div>
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="form-label">Tarif (Rp) *</label>
                            <input type="number" step="500" min="0" name="price" required class="form-input text-sm" value="75000">
                        </div>
                        <div>
                            <label class="form-label">Satuan *</label>
                            <input type="text" name="unit" required class="form-input text-sm" value="kunjungan">
                        </div>
                    </div>
                    <div>
                        <label class="form-label">Keterangan</label>
                        <textarea name="description" rows="2" class="form-input text-xs"></textarea>
                    </div>
                    <button type="submit" class="button-primary w-full min-h-[44px] text-xs">Simpan Layanan</button>
                </form>
            @endif

            <div class="{{ $clinic->isReadOnly() ? 'lg:col-span-12' : 'lg:col-span-8' }} bg-white rounded-2xl border border-slate-200 p-6 space-y-4">
                <h2 class="font-outfit text-lg font-bold text-slate-900">Daftar Layanan Klinik ({{ $services->count() }})</h2>
                @if($services->isEmpty())
                    <div class="py-10 text-center text-xs text-slate-600">Belum ada layanan atau tindakan terdaftar.</div>
                @else
                    <div class="divide-y divide-slate-200">
                        @foreach($services as $svc)
                            <div class="py-4 space-y-3 text-xs">
                                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                                    <div>
                                        <span class="font-bold text-sm text-slate-900">{{ $svc->name }}</span>
                                        <span class="ml-2 px-2 py-0.5 rounded bg-slate-100 text-slate-700 font-semibold">{{ $svc->category_label }}</span>
                                        @if(!$svc->is_active)
                                            <span class="ml-1 px-2 py-0.5 rounded bg-rose-100 text-rose-800 font-bold">Nonaktif</span>
                                        @endif
                                    </div>
                                    <div class="font-outfit font-bold text-base text-teal-900">
                                        Rp {{ number_format((float) $svc->price, 0, ',', '.') }} / {{ $svc->unit }}
                                    </div>
                                </div>
                                @if(!$clinic->isReadOnly())
                                    <div class="flex flex-wrap items-center gap-2">
                                        <form method="POST" action="{{ route('vetmu.services.update', $svc) }}" class="flex flex-wrap items-center gap-2 flex-1">
                                            @csrf
                                            @method('PUT')
                                            <input type="text" name="name" value="{{ $svc->name }}" required class="form-input text-xs py-1.5 flex-1 min-w-[140px]">
                                            <input type="hidden" name="category" value="{{ $svc->category }}">
                                            <input type="hidden" name="unit" value="{{ $svc->unit }}">
                                            <input type="number" step="500" min="0" name="price" value="{{ (int) $svc->price }}" required class="form-input text-xs py-1.5 w-32">
                                            <label class="flex items-center gap-1 text-[11px]">
                                                <input type="checkbox" name="is_active" value="1" {{ $svc->is_active ? 'checked' : '' }} class="rounded text-teal-700">
                                                <span>Aktif</span>
                                            </label>
                                            <button type="submit" class="btn-action-secondary">Update</button>
                                        </form>
                                        <form method="POST" action="{{ route('vetmu.services.destroy', $svc) }}">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn-action-danger">Hapus</button>
                                        </form>
                                    </div>
                                @endif
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>
    </div>
</x-vetmu-layout>
