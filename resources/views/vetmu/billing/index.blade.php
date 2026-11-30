<x-vetmu-layout>
    <div class="py-6 sm:py-8 max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
        <div class="bg-white rounded-2xl border border-slate-200 p-6 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <div>
                <div class="text-xs font-bold uppercase tracking-wider text-teal-800">Kasir &amp; Tagihan (Khusus Owner)</div>
                <h1 class="font-outfit text-2xl font-bold text-slate-900 mt-1">Manajemen Invoice Kunjungan {{ $clinic->name }}</h1>
            </div>
            @if($clinic->hasFeature('allow_financial_reports'))
                <a href="{{ route('vetmu.reports.index') }}" class="button-secondary min-h-[42px] text-xs">Buka Laporan Omzet</a>
            @endif
        </div>

        <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
            <div class="bg-white p-5 rounded-2xl border border-slate-200">
                <div class="text-xs font-semibold text-slate-600">Menunggu Bayar</div>
                <div class="font-outfit text-2xl font-bold text-amber-700 mt-1">{{ $summary['unpaid_count'] }}</div>
            </div>
            <div class="bg-white p-5 rounded-2xl border border-slate-200">
                <div class="text-xs font-semibold text-slate-600">Nominal Belum Lunas</div>
                <div class="font-outfit text-xl font-bold text-slate-900 mt-1">Rp {{ number_format($summary['unpaid_total'], 0, ',', '.') }}</div>
            </div>
            <div class="bg-white p-5 rounded-2xl border border-slate-200">
                <div class="text-xs font-semibold text-slate-600">Pemasukan Hari Ini</div>
                <div class="font-outfit text-xl font-bold text-emerald-800 mt-1">Rp {{ number_format($summary['paid_today'], 0, ',', '.') }}</div>
            </div>
            <div class="bg-white p-5 rounded-2xl border border-slate-200">
                <div class="text-xs font-semibold text-slate-600">Pemasukan Bulan Ini</div>
                <div class="font-outfit text-xl font-bold text-teal-900 mt-1">Rp {{ number_format($summary['paid_month'], 0, ',', '.') }}</div>
            </div>
        </div>

        <div class="bg-white rounded-2xl border border-slate-200 p-5 space-y-4">
            <form method="GET" action="{{ route('vetmu.billing.index') }}" class="flex flex-col sm:flex-row gap-3">
                <input type="text" name="search" value="{{ $search }}" placeholder="Cari no. invoice, nama pasien, atau pemilik..." class="form-input text-xs flex-1">
                <select name="status" class="form-input text-xs sm:w-48">
                    <option value="all" {{ $status === 'all' ? 'selected' : '' }}>Semua Status</option>
                    <option value="unpaid" {{ $status === 'unpaid' ? 'selected' : '' }}>Menunggu Bayar</option>
                    <option value="draft" {{ $status === 'draft' ? 'selected' : '' }}>Draf</option>
                    <option value="paid" {{ $status === 'paid' ? 'selected' : '' }}>Lunas</option>
                </select>
                <button type="submit" class="button-primary text-xs min-h-[40px]">Filter</button>
            </form>

            @if($invoices->isEmpty())
                <div class="py-12 text-center text-sm text-slate-600">Belum ada tagihan kunjungan. Tagihan terbentuk otomatis dari Rekam Medis SOAP.</div>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs border-collapse">
                        <thead>
                            <tr class="border-b border-slate-200 bg-slate-50 text-slate-600">
                                <th class="py-3 px-3 font-bold">No. Invoice</th>
                                <th class="py-3 px-3 font-bold">Pasien &amp; Pemilik</th>
                                <th class="py-3 px-3 font-bold">Rincian</th>
                                <th class="py-3 px-3 font-bold">Total Tagihan</th>
                                <th class="py-3 px-3 font-bold">Status</th>
                                <th class="py-3 px-3 font-bold text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200">
                            @foreach($invoices as $inv)
                                <tr>
                                    <td class="py-3 px-3 font-mono font-bold text-slate-900">{{ $inv->invoice_number }}</td>
                                    <td class="py-3 px-3">
                                        <div class="font-bold text-slate-900">{{ $inv->patient?->name ?? '-' }}</div>
                                        <div class="text-slate-600">{{ $inv->client?->name ?? '-' }}</div>
                                    </td>
                                    <td class="py-3 px-3 text-slate-700">
                                        Layanan: Rp {{ number_format((float) $inv->subtotal_services, 0, ',', '.') }} &bull;
                                        Obat: Rp {{ number_format((float) ($inv->subtotal_medicines + $inv->compounding_fee), 0, ',', '.') }}
                                    </td>
                                    <td class="py-3 px-3 font-bold text-slate-900">Rp {{ number_format((float) $inv->total_amount, 0, ',', '.') }}</td>
                                    <td class="py-3 px-3">
                                        <span class="px-2 py-0.5 rounded text-[11px] font-bold {{ $inv->isPaid() ? 'bg-emerald-100 text-emerald-900' : 'bg-amber-100 text-amber-900' }}">
                                            {{ $inv->status_label }}
                                        </span>
                                    </td>
                                    <td class="py-3 px-3 text-right">
                                        <div class="inline-flex gap-1.5">
                                            <a href="{{ route('vetmu.billing.show', $inv) }}" class="btn-action-primary">Kelola</a>
                                            <a href="{{ route('vetmu.billing.receipt', $inv) }}" target="_blank" class="btn-action-secondary">PDF</a>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="pt-3">{{ $invoices->links() }}</div>
            @endif
        </div>
    </div>
</x-vetmu-layout>
