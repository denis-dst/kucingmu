<x-vetmu-layout>
    <div class="py-6 sm:py-8 max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
        <div class="bg-white rounded-2xl border border-slate-200 p-6">
            <div class="text-xs font-bold uppercase tracking-wider text-teal-800">Farmasi &amp; Harga Resep (Khusus Owner)</div>
            <h1 class="font-outfit text-2xl font-bold text-slate-900 mt-1">Master Obat Klinik, Harga Jual &amp; Jasa Racik</h1>
            <p class="text-xs sm:text-sm text-slate-600 mt-1">Tetapkan harga jual per satuan dan biaya racikan untuk setiap obat agar otomatis terhitung di tagihan pasien.</p>
        </div>

        @if($errors->any())
            <div class="p-4 rounded-xl bg-rose-50 border border-rose-200 text-rose-950 text-xs sm:text-sm space-y-1">
                <div class="font-bold">Gagal menyimpan data obat:</div>
                @foreach($errors->all() as $err)
                    <div>&bull; {{ $err }}</div>
                @endforeach
            </div>
        @endif

        <div class="grid lg:grid-cols-12 gap-6">
            @if(!$clinic->isReadOnly())
                <div class="lg:col-span-4 space-y-6">
                    <!-- Tambah Obat Baru -->
                    <form method="POST" action="{{ route('vetmu.medicines.store') }}" class="bg-white rounded-2xl border border-slate-200 p-5 space-y-3.5">
                        @csrf
                        <h2 class="font-outfit text-base font-bold text-slate-900">+ Tambah Obat Klinik</h2>
                        <div>
                            <label class="form-label">Nama Obat *</label>
                            <input type="text" name="name" required class="form-input text-xs">
                        </div>
                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label class="form-label">Sediaan *</label>
                                <select name="dosage_form" class="form-input text-xs">
                                    @foreach(['tablet', 'kapsul', 'sirup', 'injeksi', 'salep', 'tetes', 'spot-on'] as $df)
                                        <option value="{{ $df }}">{{ ucfirst($df) }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label class="form-label">Satuan Jual *</label>
                                <input type="text" name="unit" value="tablet" required class="form-input text-xs">
                            </div>
                        </div>
                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label class="form-label">Harga Jual (Rp) *</label>
                                <input type="number" step="500" min="0" name="sell_price" value="15000" required class="form-input text-xs">
                            </div>
                            <div>
                                <label class="form-label">Jasa Racik (Rp)</label>
                                <input type="number" step="500" min="0" name="compounding_fee" value="5000" class="form-input text-xs">
                            </div>
                        </div>
                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label class="form-label">Stok Awal</label>
                                <input type="number" step="1" min="0" name="stock_qty" value="0" class="form-input text-xs">
                            </div>
                            <div>
                                <label class="form-label">Batas Stok Min.</label>
                                <input type="number" step="1" min="0" name="min_stock" value="5" class="form-input text-xs">
                            </div>
                        </div>
                        <label class="flex items-center gap-2 text-xs text-slate-700 cursor-pointer">
                            <input type="checkbox" name="track_stock" value="1" class="rounded text-teal-700">
                            <span>Kurangi stok otomatis saat Farmasi menyerahkan obat</span>
                        </label>
                        <button type="submit" class="button-primary w-full min-h-[42px] text-xs">Simpan Obat</button>
                    </form>

                    @if($baseMedicines->isNotEmpty())
                        <!-- Impor dari Katalog Referensi KucingMu -->
                        <form method="POST" action="{{ route('vetmu.medicines.import') }}" class="bg-white rounded-2xl border border-slate-200 p-5 space-y-3">
                            @csrf
                            <h3 class="font-outfit text-base font-bold text-slate-900">Salin dari Katalog Referensi</h3>
                            <div>
                                <label class="form-label">Pilih Obat Referensi *</label>
                                <select name="base_medicine_id" required class="form-input text-xs">
                                    @foreach($baseMedicines as $bm)
                                        <option value="{{ $bm->id }}">{{ $bm->name }} ({{ $bm->dosage_form }})</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="grid grid-cols-2 gap-3">
                                <div>
                                    <label class="form-label">Harga Jual (Rp) *</label>
                                    <input type="number" step="500" min="0" name="sell_price" value="20000" required class="form-input text-xs">
                                </div>
                                <div>
                                    <label class="form-label">Jasa Racik (Rp)</label>
                                    <input type="number" step="500" min="0" name="compounding_fee" value="5000" class="form-input text-xs">
                                </div>
                            </div>
                            <div>
                                <label class="form-label">Satuan Jual (Opsional)</label>
                                <input type="text" name="unit" placeholder="Otomatis ikut sediaan (mis. tablet, botol)" class="form-input text-xs">
                            </div>
                            <button type="submit" class="button-secondary w-full min-h-[44px] text-xs">Salin ke Katalog Klinik</button>
                        </form>
                    @endif
                </div>
            @endif

            <div class="{{ $clinic->isReadOnly() ? 'lg:col-span-12' : 'lg:col-span-8' }} bg-white rounded-2xl border border-slate-200 p-6 space-y-4">
                <h2 class="font-outfit text-lg font-bold text-slate-900">Katalog Obat Klinik ({{ $medicines->count() }})</h2>
                @if($medicines->isEmpty())
                    <div class="py-10 text-center text-xs text-slate-600">Belum ada obat terdaftar di katalog klinik.</div>
                @else
                    <div class="divide-y divide-slate-200">
                        @foreach($medicines as $med)
                            <div class="py-4 space-y-2.5 text-xs">
                                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                                    <div>
                                        <span class="font-bold text-sm text-slate-900">{{ $med->name }}</span>
                                        <span class="ml-2 px-2 py-0.5 rounded bg-slate-100 text-slate-700 font-semibold uppercase">{{ $med->dosage_form }}</span>
                                        @if($med->isLowStock())
                                            <span class="ml-1 px-2 py-0.5 rounded bg-rose-100 text-rose-800 font-bold">Stok Menipis</span>
                                        @endif
                                    </div>
                                    <div class="font-bold text-teal-900">
                                        Rp {{ number_format((float) $med->sell_price, 0, ',', '.') }} / {{ $med->unit }}
                                        @if((float) $med->compounding_fee > 0)
                                            <span class="text-slate-600 font-normal">&bull; Racik: Rp {{ number_format((float) $med->compounding_fee, 0, ',', '.') }}</span>
                                        @endif
                                    </div>
                                </div>
                                @if(!$clinic->isReadOnly())
                                    <div class="flex flex-wrap items-center gap-2">
                                        <form method="POST" action="{{ route('vetmu.medicines.update', $med) }}" class="flex flex-wrap items-center gap-2 flex-1">
                                            @csrf
                                            @method('PUT')
                                            <input type="hidden" name="name" value="{{ $med->name }}">
                                            <input type="hidden" name="dosage_form" value="{{ $med->dosage_form }}">
                                            <input type="hidden" name="unit" value="{{ $med->unit }}">
                                            <label class="text-[11px] text-slate-600">Harga:
                                                <input type="number" step="500" min="0" name="sell_price" value="{{ (int) $med->sell_price }}" class="form-input text-xs py-1 px-2 w-28 inline-block">
                                            </label>
                                            <label class="text-[11px] text-slate-600">Racik:
                                                <input type="number" step="500" min="0" name="compounding_fee" value="{{ (int) $med->compounding_fee }}" class="form-input text-xs py-1 px-2 w-24 inline-block">
                                            </label>
                                            <label class="text-[11px] text-slate-600">Stok:
                                                <input type="number" step="1" min="0" name="stock_qty" value="{{ (int) $med->stock_qty }}" class="form-input text-xs py-1 px-2 w-20 inline-block">
                                            </label>
                                            <input type="hidden" name="track_stock" value="{{ $med->track_stock ? 1 : 0 }}">
                                            <input type="hidden" name="is_active" value="1">
                                            <button type="submit" class="btn-action-secondary">Simpan</button>
                                        </form>
                                        <form method="POST" action="{{ route('vetmu.medicines.destroy', $med) }}">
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
