<x-app-layout>
    <div class="py-8 max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
        <div class="bg-white rounded-2xl border border-slate-200 p-6 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <div>
                <div class="text-xs font-bold uppercase tracking-wider text-teal-800">Verifikasi Pembayaran VetMu</div>
                <h1 class="font-outfit text-2xl font-bold text-slate-900 mt-1">Riwayat & Persetujuan Langganan Klinik</h1>
            </div>
            <a href="{{ route('admin.vetmu.index') }}" class="button-secondary text-xs min-h-[40px]">Kembali ke Klinik</a>
        </div>

        @if(session('success'))
            <div class="p-4 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-950 text-xs sm:text-sm font-medium">{{ session('success') }}</div>
        @endif

        <div class="bg-white rounded-2xl border border-slate-200 p-5 space-y-4">
            <div class="flex flex-wrap gap-2 text-xs">
                @foreach(['all' => 'Semua', 'waiting_verification' => 'Menunggu Verifikasi', 'paid' => 'Lunas', 'rejected' => 'Ditolak', 'pending' => 'Pending Gateway'] as $key => $label)
                    <a href="{{ route('admin.vetmu.payments', ['status' => $key]) }}"
                        class="px-3.5 py-2 rounded-lg font-semibold {{ $status === $key ? 'bg-teal-700 text-white' : 'bg-slate-100 text-slate-700 hover:bg-slate-200' }}">
                        {{ $label }}
                    </a>
                @endforeach
            </div>

            @if($payments->isEmpty())
                <div class="py-12 text-center text-sm text-slate-600">Belum ada transaksi pembayaran langganan VetMu.</div>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs border-collapse">
                        <thead>
                            <tr class="border-b border-slate-200 bg-slate-50 text-slate-600">
                                <th class="py-3 px-3 font-bold">Invoice</th>
                                <th class="py-3 px-3 font-bold">Klinik & Paket</th>
                                <th class="py-3 px-3 font-bold">Kanal & Pengirim</th>
                                <th class="py-3 px-3 font-bold">Bukti / Status</th>
                                <th class="py-3 px-3 font-bold">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200">
                            @foreach($payments as $pay)
                                <tr>
                                    <td class="py-3 px-3 align-top">
                                        <div class="font-mono font-bold text-slate-900">{{ $pay->invoice_number }}</div>
                                        <div class="font-bold text-teal-800 mt-0.5">Rp {{ number_format((float) $pay->amount, 0, ',', '.') }}</div>
                                        <div class="text-slate-600">{{ $pay->created_at->format('d M Y H:i') }}</div>
                                    </td>
                                    <td class="py-3 px-3 align-top">
                                        <div class="font-bold text-slate-900">{{ $pay->clinic?->name }}</div>
                                        <div class="text-slate-600">{{ $pay->plan?->name }} ({{ $pay->plan?->duration_days }} hari)</div>
                                    </td>
                                    <td class="py-3 px-3 align-top text-slate-700">
                                        <div class="font-semibold">{{ strtoupper($pay->payment_channel) }} &bull; {{ $pay->payment_method_label }}</div>
                                        @if($pay->sender_name)
                                            <div>Pengirim: {{ $pay->sender_name }} ({{ $pay->sender_bank }})</div>
                                        @endif
                                    </td>
                                    <td class="py-3 px-3 align-top space-y-1.5">
                                        <span class="px-2 py-0.5 rounded text-[11px] font-bold {{ $pay->status === 'paid' ? 'bg-emerald-100 text-emerald-900' : ($pay->status === 'rejected' ? 'bg-rose-100 text-rose-800' : 'bg-amber-100 text-amber-900') }}">
                                            {{ $pay->status_label }}
                                        </span>
                                        @if($pay->proof_url)
                                            <div><a href="{{ $pay->proof_url }}" target="_blank" class="text-teal-800 font-bold underline">Lihat Bukti Bayar</a></div>
                                        @endif
                                        @if($pay->admin_notes)
                                            <div class="text-[11px] text-slate-600">Catatan: {{ $pay->admin_notes }}</div>
                                        @endif
                                    </td>
                                    <td class="py-3 px-3 align-top">
                                        @if(in_array($pay->status, ['waiting_verification', 'pending']))
                                            <div class="space-y-2 min-w-[200px]">
                                                <form method="POST" action="{{ route('admin.vetmu.payments.approve', $pay) }}">
                                                    @csrf
                                                    <input type="hidden" name="admin_notes" value="Pembayaran diverifikasi Superadmin.">
                                                    <button type="submit" class="btn-action-primary w-full py-1.5">Setujui & Aktifkan</button>
                                                </form>
                                                <form method="POST" action="{{ route('admin.vetmu.payments.reject', $pay) }}" class="flex gap-1">
                                                    @csrf
                                                    <input type="text" name="admin_notes" required placeholder="Alasan tolak..." class="text-[11px] rounded-lg border-slate-300 py-1 px-2 flex-1">
                                                    <button type="submit" class="btn-action-danger py-1 px-2">Tolak</button>
                                                </form>
                                            </div>
                                        @else
                                            <span class="text-slate-600">Selesai diproses</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="pt-3">{{ $payments->links() }}</div>
            @endif
        </div>
    </div>
</x-app-layout>
