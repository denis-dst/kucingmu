<x-vetmu-layout>
    @php
        $rec = $prescription->medicalRecord;
        $inv = $rec?->vetInvoice;
        $requiresPaymentFirst = $clinic->hasFeature('allow_billing_invoice') && (!$inv || !$inv->isPaid());
    @endphp
    <div class="py-6 sm:py-8 max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
        <div>
            <a href="{{ route('vetmu.farmasi.prescriptions.index') }}" class="text-xs font-bold text-teal-800 hover:underline">&larr; Kembali ke Antrean Farmasi</a>
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 mt-1">
                <h1 class="font-outfit text-2xl font-bold text-slate-900">Resep #{{ $prescription->prescription_number }}</h1>
                <div class="flex flex-wrap gap-2">
                    @if($clinic->hasFeature('allow_billing_invoice'))
                        <span class="px-3 py-1 rounded-full text-xs font-bold {{ $requiresPaymentFirst ? 'bg-rose-100 text-rose-900' : 'bg-teal-100 text-teal-900' }}">
                            {{ $requiresPaymentFirst ? 'Kasir: Belum Lunas' : 'Kasir: Lunas' }}
                        </span>
                    @endif
                    <span class="px-3 py-1 rounded-full text-xs font-bold {{ $prescription->isDispensed() ? 'bg-emerald-100 text-emerald-900' : 'bg-amber-100 text-amber-900' }}">
                        {{ $prescription->isDispensed() ? 'Sudah Diserahkan' : ($requiresPaymentFirst ? 'Menunggu Kasir' : 'Siap Diserahkan') }}
                    </span>
                </div>
            </div>
        </div>

        <div class="bg-white rounded-2xl border border-slate-200 p-6 space-y-4 text-xs">
            <div class="grid sm:grid-cols-2 gap-4 pb-4 border-b border-slate-200">
                <div>
                    <div class="text-slate-600">Pasien &amp; Spesies</div>
                    <div class="font-bold text-sm text-slate-900">{{ $rec?->patient_name }} ({{ $rec?->patient_species_label }})</div>
                    <div class="text-slate-700">Pemilik: {{ $rec?->owner_name }} ({{ $rec?->owner_phone }})</div>
                </div>
                <div>
                    <div class="text-slate-600">Dokter Penulis Resep</div>
                    <div class="font-bold text-sm text-slate-900">{{ $rec?->doctor?->name ?? '-' }}</div>
                    <div class="text-slate-700">Diagnosis: {{ $rec?->primaryDiagnosis?->diagnosis_name ?? '-' }}</div>
                </div>
            </div>

            <div class="space-y-3">
                <h2 class="font-outfit text-base font-bold text-slate-900">Rincian Item Resep</h2>
                @if($prescription->isManual())
                    <div class="p-4 rounded-xl bg-amber-50 border border-amber-200 text-amber-950">
                        <strong>Resep Manual:</strong> {{ $prescription->notes ?: 'Lihat lembar resep kertas fisik dokter.' }}
                    </div>
                @else
                    <div class="divide-y divide-slate-200">
                        @foreach($prescription->items as $item)
                            <div class="py-3 space-y-1">
                                <div class="font-bold text-sm text-slate-900">
                                    {{ $item->is_racikan ? ('Racikan: ' . ($item->racikan_name ?: $item->medicine_name_snapshot)) : $item->medicine_name_snapshot }}
                                </div>
                                @if($item->is_racikan && $item->composition)
                                    <div class="p-2 rounded bg-slate-50 border border-slate-200 text-slate-800">
                                        <strong>Komposisi:</strong> {{ $item->composition }}
                                    </div>
                                @endif
                                <div class="text-slate-700">
                                    Sediaan: {{ ucfirst($item->dosage_form) }} &bull;
                                    @if(!$item->is_racikan) Dosis: {{ $item->dose_value }} {{ $item->dose_unit }} &bull; @endif
                                    Frekuensi: {{ $item->frequency_value }} &bull;
                                    Durasi: {{ $item->duration_value }} &bull;
                                    Jumlah: <strong>{{ (int) round((float) $item->quantity_value) }} {{ $item->quantity_unit }}</strong>
                                </div>
                                <div class="text-slate-700 italic">Aturan pakai: {{ $item->usage_instructions }}</div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>

            @if(!$prescription->isDispensed())
                @if($requiresPaymentFirst)
                    <div class="p-4 rounded-xl bg-amber-50 border border-amber-300 text-amber-950 space-y-2.5">
                        <div class="font-bold text-sm">Menunggu Pelunasan di Kasir</div>
                        <p>
                            Sesuai alur pelayanan klinik, obat baru dapat diserahkan setelah tagihan
                            <strong class="font-mono">{{ $inv?->invoice_number ?: '' }}</strong> dilunasi di Kasir.
                        </p>
                        @if($membership->isOwner() && $inv)
                            <a href="{{ route('vetmu.billing.show', $inv) }}" class="button-primary min-h-[44px] text-xs inline-flex">
                                Proses Pembayaran di Kasir &rarr;
                            </a>
                        @endif
                    </div>
                @elseif(!$clinic->isReadOnly() && $membership->canDispensePharmacy())
                    <form method="POST" action="{{ route('vetmu.farmasi.prescriptions.dispense', $prescription) }}" class="pt-4 border-t border-slate-200 space-y-3">
                        @csrf
                        <div>
                            <label class="form-label">Catatan Penyerahan Obat (Opsional)</label>
                            <textarea name="dispense_notes" rows="2" class="form-input text-xs" placeholder="Misal: Sudah dijelaskan cara pemberian spuit ke pemilik..."></textarea>
                        </div>
                        <button type="submit" class="button-primary min-h-[44px] text-xs">
                            Tandai Sudah Disiapkan &amp; Diserahkan ke Pemilik
                        </button>
                    </form>
                @endif
            @elseif($prescription->isDispensed())
                <div class="p-3.5 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-950">
                    Diserahkan oleh <strong>{{ $prescription->dispenser?->name ?? '-' }}</strong> pada {{ $prescription->dispensed_at?->format('d M Y, H:i') }}.
                    @if($prescription->dispense_notes)
                        <div class="mt-1">Catatan: {{ $prescription->dispense_notes }}</div>
                    @endif
                </div>
            @endif
        </div>
    </div>
</x-vetmu-layout>
