<x-vetmu-layout>
    <div class="py-6 sm:py-8 max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
        <div class="bg-white rounded-2xl border border-slate-200 p-6 flex flex-col md:flex-row md:items-center justify-between gap-4">
            <div>
                <div class="text-xs font-bold uppercase tracking-wider text-teal-800">Analitik Keuangan (Khusus Owner)</div>
                <h1 class="font-outfit text-2xl font-bold text-slate-900 mt-1">Laporan Omzet {{ $clinic->name }}</h1>
            </div>
            <form method="GET" action="{{ route('vetmu.reports.index') }}" class="flex flex-wrap items-center gap-2 text-xs">
                <input type="date" name="start" value="{{ $start->format('Y-m-d') }}" class="form-input text-xs w-auto">
                <span class="text-slate-600">s/d</span>
                <input type="date" name="end" value="{{ $end->format('Y-m-d') }}" class="form-input text-xs w-auto">
                <button type="submit" class="button-primary min-h-[40px] text-xs">Terapkan</button>
            </form>
        </div>

        <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
            <div class="bg-white p-5 rounded-2xl border border-slate-200">
                <div class="text-xs font-semibold text-slate-600">Total Omzet Lunas</div>
                <div class="font-outfit text-2xl font-bold text-teal-900 mt-1">Rp {{ number_format($totals['grand_total'], 0, ',', '.') }}</div>
                <div class="text-[11px] text-slate-600 mt-1">{{ $totals['invoices_count'] }} transaksi lunas</div>
            </div>
            <div class="bg-white p-5 rounded-2xl border border-slate-200">
                <div class="text-xs font-semibold text-slate-600">Pendapatan Layanan/Tindakan</div>
                <div class="font-outfit text-xl font-bold text-slate-900 mt-1">Rp {{ number_format($totals['services'], 0, ',', '.') }}</div>
            </div>
            <div class="bg-white p-5 rounded-2xl border border-slate-200">
                <div class="text-xs font-semibold text-slate-600">Pendapatan Obat &amp; Racikan</div>
                <div class="font-outfit text-xl font-bold text-slate-900 mt-1">Rp {{ number_format($totals['medicines'] + $totals['compounding'], 0, ',', '.') }}</div>
            </div>
            <div class="bg-white p-5 rounded-2xl border border-slate-200">
                <div class="text-xs font-semibold text-slate-600">Total Diskon Diberikan</div>
                <div class="font-outfit text-xl font-bold text-amber-700 mt-1">Rp {{ number_format($totals['discount'], 0, ',', '.') }}</div>
            </div>
        </div>

        <div class="bg-white rounded-2xl border border-slate-200 p-6 space-y-4">
            <h2 class="font-outfit text-lg font-bold text-slate-900">Rincian Transaksi Lunas</h2>
            @if($paidInvoices->isEmpty())
                <div class="py-10 text-center text-xs text-slate-600">Tidak ada transaksi lunas pada rentang tanggal ini.</div>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs border-collapse">
                        <thead>
                            <tr class="border-b border-slate-200 bg-slate-50 text-slate-600">
                                <th class="py-2.5 px-3 font-bold">Tanggal Lunas</th>
                                <th class="py-2.5 px-3 font-bold">No. Invoice</th>
                                <th class="py-2.5 px-3 font-bold">Pasien &amp; Pemilik</th>
                                <th class="py-2.5 px-3 font-bold">Metode</th>
                                <th class="py-2.5 px-3 font-bold text-right">Total</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200">
                            @foreach($paidInvoices as $inv)
                                <tr>
                                    <td class="py-2.5 px-3 text-slate-700">{{ $inv->paid_at?->format('d M Y, H:i') }}</td>
                                    <td class="py-2.5 px-3 font-mono font-bold text-slate-900">
                                        <a href="{{ route('vetmu.billing.show', $inv) }}" class="text-teal-800 hover:underline">{{ $inv->invoice_number }}</a>
                                    </td>
                                    <td class="py-2.5 px-3">{{ $inv->patient?->name ?? '-' }} ({{ $inv->client?->name ?? '-' }})</td>
                                    <td class="py-2.5 px-3">{{ $inv->payment_method_label }}</td>
                                    <td class="py-2.5 px-3 text-right font-bold">Rp {{ number_format((float) $inv->total_amount, 0, ',', '.') }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </div>
</x-vetmu-layout>
