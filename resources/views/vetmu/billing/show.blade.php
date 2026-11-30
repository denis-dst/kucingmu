<x-vetmu-layout>
    @php
        $medRecord = $invoice->medicalRecord;
        $recordPrescriptions = $medRecord ? $medRecord->prescriptions : collect();
        $activePrescription = $recordPrescriptions->first();
        $recordedPlans = $medRecord ? $medRecord->plans->whereNotNull('vet_service_id') : collect();
    @endphp
    <div class="py-6 sm:py-8 max-w-5xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <div>
                <a href="{{ route('vetmu.billing.index') }}" class="text-xs font-bold text-teal-800 hover:underline">&larr; Kembali ke Kasir</a>
                <h1 class="font-outfit text-2xl font-bold text-slate-900 mt-1">Invoice #{{ $invoice->invoice_number }}</h1>
            </div>
            <div class="flex flex-wrap gap-2">
                <a href="{{ route('vetmu.billing.receipt', $invoice) }}" target="_blank" class="button-secondary min-h-[40px] text-xs">Unduh Kwitansi PDF</a>
                @if($medRecord)
                    <a href="{{ route('vetmu.medical-records.show', $medRecord) }}" class="button-secondary min-h-[40px] text-xs">Lihat SOAP</a>
                @endif
                @if($invoice->isPaid() && $activePrescription && $membership->canAccessPharmacy())
                    <a href="{{ route('vetmu.farmasi.prescriptions.show', $activePrescription) }}" class="button-primary min-h-[40px] text-xs">Lanjut ke Farmasi &rarr;</a>
                @endif
            </div>
        </div>

        @if($errors->any())
            <div class="p-4 rounded-xl bg-rose-50 border border-rose-200 text-rose-950 text-xs space-y-1">
                @foreach($errors->all() as $err)
                    <div>&bull; {{ $err }}</div>
                @endforeach
            </div>
        @endif

        @if($invoice->isPaid() && $activePrescription)
            <div class="p-4 rounded-2xl bg-emerald-50 border border-emerald-200 flex flex-col sm:flex-row sm:items-center justify-between gap-3 text-xs text-emerald-950">
                <div>
                    <div class="font-bold text-sm">Pembayaran Lunas - Lanjut Pengambilan Obat di Farmasi</div>
                    <div>
                        Resep <span class="font-mono font-bold">#{{ $activePrescription->prescription_number }}</span>
                        ({{ $activePrescription->isDispensed() ? 'Sudah Diserahkan' : 'Siap Diambil di Farmasi' }})
                    </div>
                </div>
                @if($membership->canAccessPharmacy())
                    <a href="{{ route('vetmu.farmasi.prescriptions.show', $activePrescription) }}" class="button-primary min-h-[40px] text-xs shrink-0">
                        Buka Resep di Farmasi &rarr;
                    </a>
                @endif
            </div>
        @endif

        <div class="bg-white rounded-2xl border border-slate-200 p-6 space-y-6">
            <div class="grid sm:grid-cols-3 gap-4 text-xs pb-4 border-b border-slate-200">
                <div>
                    <div class="text-slate-600">Pasien &amp; Pemilik</div>
                    <div class="font-bold text-sm text-slate-900">{{ $invoice->patient?->name ?? '-' }}</div>
                    <div class="text-slate-700">{{ $invoice->client?->name ?? '-' }} ({{ $invoice->client?->phone ?: '-' }})</div>
                </div>
                <div>
                    <div class="text-slate-600">Status Pembayaran</div>
                    <div class="font-bold text-sm {{ $invoice->isPaid() ? 'text-emerald-800' : 'text-amber-800' }}">{{ $invoice->status_label }}</div>
                    @if($invoice->paid_at)
                        <div class="text-slate-600">{{ $invoice->paid_at->format('d M Y, H:i') }} ({{ $invoice->payment_method_label }})</div>
                    @endif
                </div>
                <div class="sm:text-right">
                    <div class="text-slate-600">Total Tagihan</div>
                    <div class="font-outfit text-2xl font-extrabold text-teal-900">Rp {{ number_format((float) $invoice->total_amount, 0, ',', '.') }}</div>
                </div>
            </div>

            @if($medRecord)
                <div class="p-4 rounded-xl bg-slate-50 border border-slate-200 space-y-2 text-xs">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <span class="font-bold uppercase tracking-wider text-teal-900">Ringkasan Pemeriksaan &amp; Resep Dokter ({{ $medRecord->record_number }})</span>
                        <span class="text-slate-600">Dokter: <strong>{{ $medRecord->doctor?->name ?? '-' }}</strong> &bull; Diagnosis: <strong>{{ $medRecord->primaryDiagnosis?->diagnosis_name ?? '-' }}</strong></span>
                    </div>
                    <div class="grid md:grid-cols-2 gap-3 pt-1">
                        <div>
                            <div class="font-semibold text-slate-700">Layanan / Tindakan Tercatat:</div>
                            @if($recordedPlans->isNotEmpty())
                                <ul class="list-disc list-inside text-slate-800 mt-0.5">
                                    @foreach($recordedPlans as $pl)
                                        <li>{{ $pl->vetService?->name ?: $pl->description }} (Rp {{ number_format((float) ($pl->fee_amount ?? $pl->vetService?->price ?? 0), 0, ',', '.') }})</li>
                                    @endforeach
                                </ul>
                            @elseif($medRecord->treatment_notes)
                                <div class="text-slate-800 mt-0.5">{{ $medRecord->treatment_notes }}</div>
                            @else
                                <div class="text-slate-600 italic mt-0.5">Belum ada tindakan layanan dipilih pada SOAP. Anda dapat menambahkan dari form di bawah.</div>
                            @endif
                        </div>
                        <div>
                            <div class="font-semibold text-slate-700">Resep Dokter:</div>
                            @if($recordPrescriptions->isEmpty())
                                <div class="text-slate-600 italic mt-0.5">Tidak ada resep dicatat.</div>
                            @else
                                @foreach($recordPrescriptions as $rx)
                                    @if($rx->isManual())
                                        <div class="text-amber-900 font-semibold mt-0.5">Resep Manual ({{ $rx->prescription_number }}): {{ $rx->notes ?: 'Lihat resep fisik dokter (input obat di bawah jika ditagihkan).' }}</div>
                                    @elseif($rx->items->isEmpty())
                                        <div class="text-slate-600 italic mt-0.5">Resep {{ $rx->prescription_number }} belum berisi item obat.</div>
                                    @else
                                        <ul class="list-disc list-inside text-slate-800 mt-0.5">
                                            @foreach($rx->items as $rxi)
                                                <li>
                                                    {{ $rxi->is_racikan ? ('Racikan: ' . ($rxi->racikan_name ?: $rxi->medicine_name_snapshot)) : $rxi->medicine_name_snapshot }}
                                                    (Qty: {{ (int) round((float) $rxi->quantity_value) }} {{ $rxi->quantity_unit }})
                                                </li>
                                            @endforeach
                                        </ul>
                                    @endif
                                @endforeach
                            @endif
                        </div>
                    </div>
                </div>
            @endif

            <!-- Rincian Item -->
            <div class="space-y-3">
                <h2 class="font-outfit text-base font-bold text-slate-900">Rincian Biaya Kunjungan</h2>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs border-collapse">
                        <thead>
                            <tr class="border-b border-slate-200 bg-slate-50 text-slate-600">
                                <th class="py-2.5 px-3 font-bold">Kategori</th>
                                <th class="py-2.5 px-3 font-bold">Deskripsi</th>
                                <th class="py-2.5 px-3 font-bold">Qty</th>
                                <th class="py-2.5 px-3 font-bold">Harga Satuan</th>
                                <th class="py-2.5 px-3 font-bold text-right">Subtotal</th>
                                @if(!$invoice->isPaid() && !$clinic->isReadOnly())
                                    <th class="py-2.5 px-3 font-bold text-right">Aksi</th>
                                @endif
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200">
                            @forelse($invoice->items as $item)
                                <tr>
                                    <td class="py-2.5 px-3 font-semibold">{{ $item->type_label }}</td>
                                    <td class="py-2.5 px-3 text-slate-900 font-medium">{{ $item->description }}</td>
                                    <td class="py-2.5 px-3 font-semibold">{{ (int) round((float) $item->qty) }}</td>
                                    <td class="py-2.5 px-3">Rp {{ number_format((float) $item->unit_price, 0, ',', '.') }}</td>
                                    <td class="py-2.5 px-3 text-right font-bold">Rp {{ number_format((float) $item->subtotal, 0, ',', '.') }}</td>
                                    @if(!$invoice->isPaid() && !$clinic->isReadOnly())
                                        <td class="py-2.5 px-3 text-right">
                                            <div class="inline-flex items-center gap-1.5">
                                                <form method="POST" action="{{ route('vetmu.billing.items.update', [$invoice, $item]) }}" class="inline-flex items-center gap-1">
                                                    @csrf
                                                    @method('PUT')
                                                    <input type="number" step="1" min="1" name="qty" value="{{ (int) round((float) $item->qty) }}" class="w-16 text-[11px] rounded border-slate-300 py-1 px-1.5">
                                                    <input type="number" step="500" min="0" name="unit_price" value="{{ (int) $item->unit_price }}" class="w-24 text-[11px] rounded border-slate-300 py-1 px-1.5">
                                                    <button type="submit" class="btn-action-secondary">Set</button>
                                                </form>
                                                <form method="POST" action="{{ route('vetmu.billing.items.destroy', [$invoice, $item]) }}">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="btn-action-danger">Hapus</button>
                                                </form>
                                            </div>
                                        </td>
                                    @endif
                                </tr>
                            @empty
                                <tr><td colspan="6" class="py-6 text-center text-slate-600">Belum ada item biaya pada tagihan ini.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            @if(!$invoice->isPaid() && !$clinic->isReadOnly())
                <!-- Tambah Item Biaya Manual / Layanan / Obat -->
                <div class="grid md:grid-cols-2 gap-6 pt-4 border-t border-slate-200">
                    <form method="POST" action="{{ route('vetmu.billing.items.store', $invoice) }}" class="p-4 rounded-xl bg-slate-50 border border-slate-200 space-y-3 text-xs"
                        x-data="{
                            services: {{ json_encode($services->map(fn($s) => ['id' => $s->id, 'name' => $s->name, 'price' => (float) $s->price])->values(), JSON_HEX_APOS | JSON_HEX_AMP) }},
                            medicines: {{ json_encode($medicines->map(fn($m) => ['id' => $m->id, 'name' => $m->name, 'price' => (float) $m->sell_price])->values(), JSON_HEX_APOS | JSON_HEX_AMP) }},
                            pickService(id) {
                                const svc = this.services.find(s => String(s.id) === String(id));
                                if (svc) {
                                    this.$refs.medSelect && (this.$refs.medSelect.value = '');
                                    this.$refs.desc.value = svc.name;
                                    this.$refs.price.value = Math.round(svc.price);
                                    this.$refs.type.value = 'service';
                                }
                            },
                            pickMedicine(id) {
                                const med = this.medicines.find(m => String(m.id) === String(id));
                                if (med) {
                                    this.$refs.svcSelect && (this.$refs.svcSelect.value = '');
                                    this.$refs.desc.value = med.name;
                                    this.$refs.price.value = Math.round(med.price);
                                    this.$refs.type.value = 'medicine';
                                }
                            }
                        }">
                        @csrf
                        <div class="font-bold text-slate-900">+ Tambah Item Biaya ke Tagihan</div>
                        @if($services->isNotEmpty())
                            <div>
                                <label class="form-label">Isi Cepat dari Layanan / Tindakan Klinik</label>
                                <select name="vet_service_id" x-ref="svcSelect" @change="pickService($event.target.value)" class="form-input text-xs bg-white">
                                    <option value="">-- Pilih layanan atau ketik manual --</option>
                                    @foreach($services as $svc)
                                        <option value="{{ $svc->id }}">{{ $svc->name }} (Rp {{ number_format((float) $svc->price, 0, ',', '.') }})</option>
                                    @endforeach
                                </select>
                            </div>
                        @endif
                        @if($medicines->isNotEmpty())
                            <div>
                                <label class="form-label">Isi Cepat dari Master Obat Klinik (/vetmu/app/medicines)</label>
                                <select name="vet_medicine_id" x-ref="medSelect" @change="pickMedicine($event.target.value)" class="form-input text-xs bg-white">
                                    <option value="">-- Pilih obat klinik atau ketik manual --</option>
                                    @foreach($medicines as $med)
                                        <option value="{{ $med->id }}">{{ $med->name }} ({{ $med->unit }}) - Rp {{ number_format((float) $med->sell_price, 0, ',', '.') }}</option>
                                    @endforeach
                                </select>
                            </div>
                        @endif
                        <div class="grid grid-cols-3 gap-2">
                            <div>
                                <label class="form-label">Tipe *</label>
                                <select name="item_type" x-ref="type" class="form-input text-xs bg-white">
                                    <option value="service">Layanan</option>
                                    <option value="medicine">Obat</option>
                                    <option value="compounding">Jasa Racik</option>
                                    <option value="other">Lainnya</option>
                                </select>
                            </div>
                            <div class="col-span-2">
                                <label class="form-label">Deskripsi *</label>
                                <input type="text" name="description" x-ref="desc" required class="form-input text-xs bg-white">
                            </div>
                        </div>
                        <div class="grid grid-cols-2 gap-2">
                            <div>
                                <label class="form-label">Qty *</label>
                                <input type="number" step="1" min="1" name="qty" value="1" required class="form-input text-xs bg-white">
                            </div>
                            <div>
                                <label class="form-label">Harga Satuan (Rp) *</label>
                                <input type="number" step="500" min="0" name="unit_price" x-ref="price" value="0" required class="form-input text-xs bg-white">
                            </div>
                        </div>
                        <button type="submit" class="button-secondary w-full min-h-[40px] text-xs">Tambahkan Item</button>
                    </form>

                    <div class="space-y-4">
                        <form method="POST" action="{{ route('vetmu.billing.discount', $invoice) }}" class="p-4 rounded-xl bg-slate-50 border border-slate-200 space-y-3 text-xs">
                            @csrf
                            @method('PUT')
                            <div class="font-bold text-slate-900">Diskon &amp; Catatan</div>
                            <div class="grid grid-cols-2 gap-2">
                                <div>
                                    <label class="form-label">Potongan Diskon (Rp)</label>
                                    <input type="number" step="500" min="0" name="discount_amount" value="{{ (int) $invoice->discount_amount }}" class="form-input text-xs bg-white">
                                </div>
                                <div>
                                    <label class="form-label">Catatan Kwitansi</label>
                                    <input type="text" name="notes" value="{{ $invoice->notes }}" class="form-input text-xs bg-white">
                                </div>
                            </div>
                            <button type="submit" class="button-secondary w-full min-h-[38px] text-xs">Terapkan Diskon</button>
                        </form>

                        <form method="POST" action="{{ route('vetmu.billing.pay', $invoice) }}" class="p-4 rounded-xl bg-teal-50 border border-teal-200 space-y-3 text-xs">
                            @csrf
                            <div class="font-bold text-teal-950 text-sm">Konfirmasi Pembayaran (Owner)</div>
                            <div class="grid grid-cols-2 gap-2">
                                <div>
                                    <label class="form-label">Metode Bayar *</label>
                                    <select name="payment_method" required class="form-input text-xs bg-white">
                                        @foreach($paymentMethods as $pmKey => $pmLabel)
                                            <option value="{{ $pmKey }}">{{ $pmLabel }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div>
                                    <label class="form-label">Nominal Diterima (Rp)</label>
                                    <input type="number" step="500" min="0" name="paid_amount" value="{{ (int) $invoice->total_amount }}" class="form-input text-xs bg-white font-bold">
                                </div>
                            </div>
                            <button type="submit" class="button-primary w-full min-h-[44px] text-xs">Tandai Lunas &amp; Selesaikan Tagihan</button>
                        </form>
                    </div>
                </div>
            @endif
        </div>
    </div>
</x-vetmu-layout>
