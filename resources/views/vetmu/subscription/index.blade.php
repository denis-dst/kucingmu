<x-vetmu-layout>
    <div class="py-6 sm:py-8 max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
        <div class="bg-white rounded-2xl border border-slate-200 p-6 flex flex-col md:flex-row md:items-center justify-between gap-4">
            <div>
                <div class="text-xs font-bold uppercase tracking-wider text-teal-800">Langganan & Paket Klinik</div>
                <h1 class="font-outfit text-2xl font-bold text-slate-900 mt-1">{{ $clinic->plan?->name ?? 'Paket VetMu' }}</h1>
                <p class="text-xs sm:text-sm text-slate-600 mt-1">
                    Status: <strong class="text-slate-900">{{ $clinic->status_label }}</strong>
                    @if($clinic->activeExpirationDate())
                        &bull; Berlaku hingga <strong>{{ $clinic->activeExpirationDate()->format('d M Y, H:i') }}</strong>
                    @endif
                </p>
            </div>
            <div class="text-xs bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 space-y-1">
                <div>Kuota Dokter: <strong>{{ $clinic->activeDoctorCount() }} / {{ $clinic->plan?->max_doctors ?? 'Bebas' }}</strong></div>
                <div>Kuota Farmasi: <strong>{{ $clinic->activePharmacistCount() }} / {{ $clinic->plan?->max_pharmacists ?? 'Bebas' }}</strong></div>
            </div>
        </div>

        <!-- Hak Fitur Paket Saat Ini -->
        <div class="bg-white rounded-2xl border border-slate-200 p-6 space-y-4">
            <h2 class="font-outfit text-lg font-bold text-slate-900">Fitur Aktif pada Paket Anda</h2>
            <div class="grid sm:grid-cols-2 lg:grid-cols-4 gap-3 text-xs">
                @foreach($featureDefinitions as $fKey => $fMeta)
                    @php $enabled = $clinic->hasFeature($fKey); @endphp
                    <div class="p-3 rounded-xl border {{ $enabled ? 'bg-teal-50/60 border-teal-200 text-slate-900' : 'bg-slate-50 border-slate-200 text-slate-500' }}">
                        <div class="font-bold">{{ $enabled ? 'Aktif' : 'Terkunci' }}: {{ $fMeta['label'] }}</div>
                        <div class="text-[11px] mt-1">{{ $fMeta['desc'] }}</div>
                    </div>
                @endforeach
            </div>
        </div>

        <!-- Upgrade / Perpanjang Langganan -->
        <div class="bg-white rounded-2xl border border-slate-200 p-6 space-y-6">
            <div>
                <h2 class="font-outfit text-lg font-bold text-slate-900">Perpanjang atau Upgrade ke Paket Premium</h2>
                <p class="text-xs text-slate-600 mt-1">Pilih paket, transfer ke rekening resmi di bawah ini, lalu unggah bukti bayar untuk diverifikasi Superadmin.</p>
            </div>

            <div class="p-4 rounded-xl bg-amber-50 border border-amber-200 text-xs text-amber-950 space-y-1">
                <div class="font-bold">Instruksi Transfer Manual:</div>
                <div>Bank: <strong>{{ $manualInfo['bank_name'] }}</strong> &bull; No. Rekening: <strong class="font-mono">{{ $manualInfo['account_number'] ?: 'Hubungi Admin KucingMu' }}</strong> &bull; a.n. <strong>{{ $manualInfo['account_holder'] }}</strong></div>
                <div>{{ $manualInfo['qris_note'] }}</div>
            </div>

            <form method="POST" action="{{ route('vetmu.subscription.checkout') }}" enctype="multipart/form-data" class="space-y-4" x-data="{ channel: 'manual' }">
                @csrf
                <div class="grid sm:grid-cols-2 gap-4">
                    <div>
                        <label for="plan_id" class="form-label">Pilih Paket Premium *</label>
                        <select id="plan_id" name="plan_id" required class="form-input text-sm">
                            @foreach($paidPlans as $p)
                                <option value="{{ $p->id }}">{{ $p->name }} - {{ $p->formatted_price }} ({{ $p->duration_days }} hari | Dokter: {{ $p->max_doctors ?? 'Bebas' }}, Farmasi: {{ $p->max_pharmacists ?? 'Bebas' }})</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="payment_channel" class="form-label">Metode Pembayaran *</label>
                        <select id="payment_channel" name="payment_channel" x-model="channel" class="form-input text-sm">
                            <option value="manual">Transfer Bank Manual (Upload Bukti)</option>
                            @if($xenditConfigured)
                                <option value="xendit">Pembayaran Otomatis Xendit (VA / QRIS / E-Wallet)</option>
                            @endif
                        </select>
                        @if(!$xenditConfigured)
                            <p class="text-[11px] text-slate-600 mt-1">Pembayaran otomatis Xendit belum diaktifkan Admin; gunakan transfer manual.</p>
                        @endif
                    </div>
                </div>

                <div x-show="channel === 'manual'" class="grid sm:grid-cols-3 gap-4 p-4 rounded-xl bg-slate-50 border border-slate-200">
                    <div>
                        <label class="form-label">Nama Pengirim Rekening *</label>
                        <input type="text" name="sender_name" :required="channel === 'manual'" class="form-input text-xs" placeholder="Nama pemilik rekening">
                    </div>
                    <div>
                        <label class="form-label">Bank Pengirim *</label>
                        <input type="text" name="sender_bank" :required="channel === 'manual'" class="form-input text-xs" placeholder="BCA / Mandiri / BRI / BSI">
                    </div>
                    <div>
                        <label class="form-label">Bukti Transfer (JPG/PNG/PDF) *</label>
                        <input type="file" name="proof" :required="channel === 'manual'" accept=".jpg,.jpeg,.png,.webp,.pdf" class="form-input text-xs">
                    </div>
                </div>

                <div class="flex justify-end">
                    <button type="submit" class="button-primary min-h-[44px] text-sm">Kirim Permintaan Pembayaran</button>
                </div>
            </form>
        </div>

        <!-- Riwayat Pembayaran Klinik -->
        <div class="bg-white rounded-2xl border border-slate-200 p-6 space-y-4">
            <h2 class="font-outfit text-lg font-bold text-slate-900">Riwayat Tagihan Langganan</h2>
            @if($payments->isEmpty())
                <div class="py-6 text-center text-xs text-slate-600">Belum ada riwayat pembayaran langganan.</div>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs border-collapse">
                        <thead>
                            <tr class="border-b border-slate-200 bg-slate-50 text-slate-600">
                                <th class="py-2.5 px-3 font-bold">No. Invoice</th>
                                <th class="py-2.5 px-3 font-bold">Paket</th>
                                <th class="py-2.5 px-3 font-bold">Nominal</th>
                                <th class="py-2.5 px-3 font-bold">Kanal</th>
                                <th class="py-2.5 px-3 font-bold">Status</th>
                                <th class="py-2.5 px-3 font-bold">Tanggal</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200">
                            @foreach($payments as $pay)
                                <tr>
                                    <td class="py-2.5 px-3 font-mono font-bold text-slate-900">{{ $pay->invoice_number }}</td>
                                    <td class="py-2.5 px-3">{{ $pay->plan?->name }}</td>
                                    <td class="py-2.5 px-3 font-semibold">Rp {{ number_format((float) $pay->amount, 0, ',', '.') }}</td>
                                    <td class="py-2.5 px-3">{{ $pay->payment_method_label }}</td>
                                    <td class="py-2.5 px-3">
                                        <span class="px-2 py-0.5 rounded text-[11px] font-bold {{ $pay->status === 'paid' ? 'bg-emerald-100 text-emerald-900' : ($pay->status === 'rejected' ? 'bg-rose-100 text-rose-800' : 'bg-amber-100 text-amber-900') }}">
                                            {{ $pay->status_label }}
                                        </span>
                                        @if($pay->admin_notes)
                                            <div class="text-[11px] text-slate-600 mt-0.5">{{ $pay->admin_notes }}</div>
                                        @endif
                                    </td>
                                    <td class="py-2.5 px-3 text-slate-600">{{ $pay->created_at->format('d M Y H:i') }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </div>
</x-vetmu-layout>
