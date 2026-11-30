<x-vetmu-layout>
    <div class="py-6 sm:py-8 max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
        <div class="bg-white rounded-2xl border border-slate-200 p-6 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <div>
                <div class="text-xs font-bold uppercase tracking-wider text-teal-800">Farmasi &amp; Apotek Klinik</div>
                <h1 class="font-outfit text-2xl font-bold text-slate-900 mt-1">Antrean Resep {{ $clinic->name }}</h1>
                <p class="text-xs sm:text-sm text-slate-600 mt-1">Verifikasi penyiapan obat reguler maupun racikan dan tandai penyerahan kepada pemilik pasien.</p>
            </div>
            <div class="flex gap-3 text-xs">
                <div class="px-3.5 py-2 rounded-xl bg-amber-50 border border-amber-200 text-amber-900">
                    Menunggu: <strong>{{ $stats['waiting_count'] }}</strong>
                </div>
                <div class="px-3.5 py-2 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-900">
                    Diserahkan: <strong>{{ $stats['dispensed_count'] }}</strong>
                </div>
            </div>
        </div>

        <div class="bg-white rounded-2xl border border-slate-200 p-5 space-y-4">
            <div class="flex flex-col md:flex-row md:items-center justify-between gap-3">
                <div class="flex flex-wrap gap-2 text-xs">
                    <a href="{{ route('vetmu.farmasi.prescriptions.index', ['status' => 'waiting', 'timeframe' => $timeframe]) }}"
                        class="px-3 py-2 rounded-lg font-semibold {{ $status === 'waiting' ? 'bg-teal-700 text-white' : 'bg-slate-100 text-slate-700' }}">Menunggu Disiapkan</a>
                    <a href="{{ route('vetmu.farmasi.prescriptions.index', ['status' => 'dispensed', 'timeframe' => $timeframe]) }}"
                        class="px-3 py-2 rounded-lg font-semibold {{ $status === 'dispensed' ? 'bg-teal-700 text-white' : 'bg-slate-100 text-slate-700' }}">Sudah Diserahkan</a>
                    <a href="{{ route('vetmu.farmasi.prescriptions.index', ['status' => 'all', 'timeframe' => $timeframe]) }}"
                        class="px-3 py-2 rounded-lg font-semibold {{ $status === 'all' ? 'bg-teal-700 text-white' : 'bg-slate-100 text-slate-700' }}">Semua</a>
                    <a href="{{ route('vetmu.farmasi.prescriptions.index', ['status' => $status, 'timeframe' => $timeframe === 'today' ? 'all' : 'today']) }}"
                        class="px-3 py-2 rounded-lg font-semibold border border-slate-300 bg-white text-slate-800">
                        {{ $timeframe === 'today' ? 'Fokus Hari Ini (Klik untuk Semua Tanggal)' : 'Semua Tanggal (Klik untuk Hari Ini)' }}
                    </a>
                </div>
                <form method="GET" action="{{ route('vetmu.farmasi.prescriptions.index') }}" class="flex gap-2">
                    <input type="hidden" name="status" value="{{ $status }}">
                    <input type="hidden" name="timeframe" value="{{ $timeframe }}">
                    <input type="text" name="search" value="{{ $search }}" placeholder="Cari no. resep, pasien, obat..." class="form-input text-xs">
                    <button type="submit" class="button-primary text-xs min-h-[38px]">Cari</button>
                </form>
            </div>

            @if($prescriptions->isEmpty())
                <div class="py-12 text-center text-sm text-slate-600">Tidak ada resep pada filter ini.</div>
            @else
                <div class="divide-y divide-slate-200">
                    @foreach($prescriptions as $rx)
                        @php
                            $rec = $rx->medicalRecord;
                            $inv = $rec?->vetInvoice;
                            $requiresPayment = $clinic->hasFeature('allow_billing_invoice') && (!$inv || !$inv->isPaid());
                        @endphp
                        <div class="py-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3 text-xs">
                            <div class="space-y-1">
                                <div class="flex items-center gap-2 flex-wrap">
                                    <span class="font-mono font-bold text-slate-900">{{ $rx->prescription_number }}</span>
                                    <span class="px-2 py-0.5 rounded bg-slate-100 text-slate-800 font-bold">{{ $rx->type_label }}</span>
                                    <span class="px-2 py-0.5 rounded font-bold {{ $rx->isDispensed() ? 'bg-emerald-100 text-emerald-900' : 'bg-amber-100 text-amber-900' }}">
                                        {{ $rx->isDispensed() ? 'Sudah Diserahkan' : 'Menunggu Disiapkan' }}
                                    </span>
                                    @if($clinic->hasFeature('allow_billing_invoice') && !$rx->isDispensed())
                                        <span class="px-2 py-0.5 rounded font-bold {{ $requiresPayment ? 'bg-rose-100 text-rose-900' : 'bg-teal-100 text-teal-900' }}">
                                            {{ $requiresPayment ? 'Menunggu Pembayaran Kasir' : 'Kasir Lunas - Siap Diambil' }}
                                        </span>
                                    @endif
                                </div>
                                <div class="text-slate-800 font-semibold">
                                    Pasien: {{ $rec?->patient_name }} ({{ $rec?->patient_species_label }}) &bull; Pemilik: {{ $rec?->owner_name }}
                                </div>
                                <div class="text-slate-600">
                                    Dokter: {{ $rec?->doctor?->name ?? '-' }} &bull; {{ $rx->items->count() }} item obat
                                    @if($inv)
                                        &bull; Tagihan: <span class="font-mono font-semibold">{{ $inv->invoice_number }}</span>
                                    @endif
                                </div>
                            </div>
                            <a href="{{ route('vetmu.farmasi.prescriptions.show', $rx) }}" class="{{ $requiresPayment && !$rx->isDispensed() ? 'button-secondary' : 'button-primary' }} min-h-[40px] text-xs shrink-0">
                                @if($rx->isDispensed())
                                    Detail Resep
                                @elseif($requiresPayment)
                                    Cek Status Kasir
                                @else
                                    Siapkan &amp; Serahkan
                                @endif
                            </a>
                        </div>
                    @endforeach
                </div>
                <div class="pt-3">{{ $prescriptions->links() }}</div>
            @endif
        </div>
    </div>
</x-vetmu-layout>
