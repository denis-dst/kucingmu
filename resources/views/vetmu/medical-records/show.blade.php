<x-vetmu-layout>
    @php
        $subj = $record->subjective;
        $primaryDiag = $record->primaryDiagnosis;
        $objectivesMap = $record->objectives->keyBy('parameter_code');
        $advices = $record->advices->keyBy('category');
        $followup = $record->followups->first();
    @endphp

    <div class="py-6 sm:py-8 max-w-5xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6" x-data="{ showAmendModal: false }" @keydown.escape.window="showAmendModal = false">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <div class="flex items-center gap-2 text-xs text-slate-600 flex-wrap">
                <a href="{{ route('vetmu.medical-records.index') }}" class="hover:text-teal-800 font-semibold">Rekam Medis</a>
                <span>&bull;</span>
                <span class="font-mono text-slate-900 font-bold">{{ $record->record_number }}</span>
                <span>&bull;</span>
                <span class="px-2 py-0.5 rounded-full text-[11px] font-bold border {{ $record->status_badge_class }}">{{ $record->status_label }}</span>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ route('vetmu.medical-records.print', $record) }}" target="_blank" class="button-secondary min-h-[40px] text-xs px-3 py-1.5">
                    Cetak Lembar Medis
                </a>

                @if($membership->isOwner() && $clinic->hasFeature('allow_billing_invoice') && !$clinic->isReadOnly())
                    @if($record->vetInvoice)
                        <a href="{{ route('vetmu.billing.show', $record->vetInvoice) }}" class="button-primary min-h-[40px] text-xs px-3 py-1.5">
                            Buka Kasir Tagihan
                        </a>
                    @else
                        <form method="POST" action="{{ route('vetmu.billing.from-record', $record) }}">
                            @csrf
                            <button type="submit" class="button-primary min-h-[40px] text-xs px-3 py-1.5">Buat Tagihan Kasir</button>
                        </form>
                    @endif
                @endif

                @if($record->isCompleted() && !$clinic->isReadOnly() && $membership->canEditSoap())
                    <button type="button" @click="showAmendModal = true" class="btn-action-secondary min-h-[40px] px-3">
                        Buat Amendemen
                    </button>
                @elseif(!$record->isCompleted() && !$clinic->isReadOnly() && $membership->canEditSoap())
                    <a href="{{ route('vetmu.medical-records.examine', $record) }}" class="button-primary min-h-[40px] text-xs px-3 py-1.5">
                        Lanjutkan SOAP &rarr;
                    </a>
                @endif
            </div>
        </div>

        @if($record->isCompleted())
            @php
                $flowInvoice = $record->vetInvoice;
                $flowRx = $record->prescriptions->first();
                $flowPaid = $flowInvoice && $flowInvoice->isPaid();
            @endphp
            <div class="bg-white rounded-2xl border border-slate-200 p-4 sm:p-5 grid sm:grid-cols-3 gap-3 text-xs">
                <div class="p-3 rounded-xl bg-emerald-50 border border-emerald-200">
                    <div class="font-bold text-emerald-900">1. Pemeriksaan Dokter</div>
                    <div class="text-emerald-800 mt-0.5">Selesai &amp; Terfinalisasi</div>
                </div>
                <div class="p-3 rounded-xl border {{ $flowPaid ? 'bg-emerald-50 border-emerald-200' : 'bg-amber-50 border-amber-300' }}">
                    <div class="font-bold {{ $flowPaid ? 'text-emerald-900' : 'text-amber-950' }}">2. Pembayaran Kasir</div>
                    <div class="{{ $flowPaid ? 'text-emerald-800' : 'text-amber-900' }} mt-0.5">
                        {{ $flowPaid ? 'Lunas (' . $flowInvoice->invoice_number . ')' : 'Menunggu Pembayaran di Kasir' }}
                    </div>
                    @if($flowInvoice && !$flowPaid && $membership->isOwner() && $clinic->hasFeature('allow_billing_invoice'))
                        <a href="{{ route('vetmu.billing.show', $flowInvoice) }}" class="inline-block mt-1.5 font-bold text-teal-800 underline">Bayar Sekarang di Kasir &rarr;</a>
                    @endif
                </div>
                <div class="p-3 rounded-xl border {{ $flowRx && $flowRx->isDispensed() ? 'bg-emerald-50 border-emerald-200' : ($flowPaid ? 'bg-teal-50 border-teal-200' : 'bg-slate-50 border-slate-200') }}">
                    <div class="font-bold text-slate-900">3. Ambil Obat di Farmasi</div>
                    <div class="text-slate-700 mt-0.5">
                        @if(!$flowRx)
                            Tidak ada resep obat
                        @elseif($flowRx->isDispensed())
                            Sudah Diserahkan Farmasi
                        @elseif($flowPaid)
                            Kasir Lunas - Siap Diambil
                        @else
                            Menunggu Pembayaran Kasir Lunas
                        @endif
                    </div>
                    @if($flowRx && $flowPaid && !$flowRx->isDispensed() && $membership->canAccessPharmacy())
                        <a href="{{ route('vetmu.farmasi.prescriptions.show', $flowRx) }}" class="inline-block mt-1.5 font-bold text-teal-800 underline">Buka Resep di Farmasi &rarr;</a>
                    @endif
                </div>
            </div>
        @endif

        <div class="bg-white rounded-2xl border border-slate-200 shadow-xs overflow-hidden">
            <div class="p-6 md:p-8 border-b border-slate-200 bg-slate-50 flex flex-col md:flex-row md:items-center justify-between gap-4">
                <div class="flex items-center gap-4">
                    @if($logoSrc = ($clinic->logo_data_uri ?: $clinic->logo_url))
                        <img src="{{ $logoSrc }}" alt="Logo {{ $clinic->name }}" class="w-12 h-12 rounded-xl object-contain border border-slate-200 bg-white p-1">
                    @else
                        <div class="w-12 h-12 rounded-xl bg-teal-800 text-white font-outfit font-bold flex items-center justify-center">VM</div>
                    @endif
                    <div>
                        <div class="text-[11px] font-bold text-teal-800 uppercase tracking-wider">{{ $clinic->name }}</div>
                        <h1 class="font-outfit text-2xl font-bold text-slate-900">Lembar Catatan Medis &amp; SOAP</h1>
                        <p class="text-xs text-slate-600">{{ $clinic->address ?: $clinic->city }} @if($clinic->sip_number) &bull; SIP: {{ $clinic->sip_number }} @endif</p>
                    </div>
                </div>
                <div class="text-left md:text-right text-xs text-slate-700 font-mono space-y-0.5">
                    <div>No. RM: <strong class="text-slate-900 text-sm">{{ $record->record_number }}</strong></div>
                    <div class="font-sans">Layanan: <strong>{{ $record->service_type_label }}</strong></div>
                    <div class="font-sans">Waktu: {{ $record->created_at->format('d M Y, H:i') }}</div>
                </div>
            </div>

            <div class="p-6 md:p-8 space-y-8">
                <!-- Identitas Pasien -->
                <div class="grid md:grid-cols-2 gap-6 p-4 rounded-xl border border-slate-200 bg-slate-50 text-xs">
                    <div class="space-y-1">
                        <div class="font-bold uppercase tracking-wider text-slate-600 text-[11px]">Identitas Pasien</div>
                        <div class="font-outfit font-bold text-slate-900 text-base">{{ $record->patient_name }} ({{ $record->patient_species_label }})</div>
                        <div>Ras: <strong>{{ $record->patient_breed }}</strong> &bull; Kelamin: <strong>{{ $record->patient_gender_label }}</strong></div>
                        @if($record->patient_code)
                            <div>No. Pasien: <span class="font-mono font-bold text-teal-800">{{ $record->patient_code }}</span></div>
                        @endif
                    </div>
                    <div class="space-y-1">
                        <div class="font-bold uppercase tracking-wider text-slate-600 text-[11px]">Pemilik &amp; Dokter Pemeriksa</div>
                        <div>Pemilik: <strong class="text-slate-900">{{ $record->owner_name }}</strong></div>
                        <div>Telepon: <span class="text-slate-800">{{ $record->owner_phone }}</span></div>
                        <div class="pt-1 border-t border-slate-200">Dokter Pemeriksa: <strong class="text-slate-900">{{ $record->doctor?->name ?? '-' }}</strong></div>
                    </div>
                </div>

                <!-- S: Subjective -->
                <div class="space-y-3">
                    <h2 class="font-outfit font-bold text-slate-900 text-base border-b border-slate-200 pb-2">S. Subjective (Anamnesa)</h2>
                    <div class="grid md:grid-cols-2 gap-4 text-xs">
                        <div class="p-3 rounded-xl bg-slate-50 border border-slate-200">
                            <div class="font-semibold text-slate-600 mb-1">Keluhan Utama Pemilik:</div>
                            <div class="text-slate-900">{{ $subj?->member_complaint ?? $record->chief_complaint }}</div>
                        </div>
                        <div class="p-3 rounded-xl bg-slate-50 border border-slate-200">
                            <div class="font-semibold text-slate-600 mb-1">Klarifikasi Dokter:</div>
                            <div class="text-slate-900">{{ $subj?->doctor_clarification ?: 'Tidak ada catatan tambahan.' }}</div>
                        </div>
                    </div>
                    <div class="grid grid-cols-2 md:grid-cols-4 gap-3 text-xs">
                        <div class="p-2.5 rounded-lg bg-slate-50 border border-slate-200"><span class="text-slate-600 block">Onset</span><strong>{{ $subj?->symptom_onset ?? '-' }}</strong></div>
                        <div class="p-2.5 rounded-lg bg-slate-50 border border-slate-200"><span class="text-slate-600 block">Nafsu Makan</span><strong>{{ $subj?->appetite_history ?? 'Normal' }}</strong></div>
                        <div class="p-2.5 rounded-lg bg-slate-50 border border-slate-200"><span class="text-slate-600 block">Pola Minum</span><strong>{{ $subj?->drinking_history ?? 'Normal' }}</strong></div>
                        <div class="p-2.5 rounded-lg bg-slate-50 border border-slate-200"><span class="text-slate-600 block">Urin / BAB</span><strong>{{ $subj?->urination_history ?? 'Normal' }} / {{ $subj?->defecation_history ?? 'Normal' }}</strong></div>
                    </div>
                </div>

                <!-- O: Objective -->
                <div class="space-y-3">
                    <h2 class="font-outfit font-bold text-slate-900 text-base border-b border-slate-200 pb-2">O. Objective (Pemeriksaan Fisik)</h2>
                    <div class="grid grid-cols-2 md:grid-cols-4 gap-3 text-xs">
                        <div class="p-3 rounded-xl bg-teal-50 border border-teal-200"><span class="text-slate-600 block">Berat Badan</span><strong class="text-teal-950 text-base">{{ $record->weight }} kg</strong></div>
                        <div class="p-3 rounded-xl bg-teal-50 border border-teal-200"><span class="text-slate-600 block">Suhu Tubuh</span><strong class="text-teal-950 text-base">{{ $record->temperature }} °C</strong></div>
                        <div class="p-3 rounded-xl bg-slate-50 border border-slate-200"><span class="text-slate-600 block">Denyut Jantung</span><strong>{{ $objectivesMap['heart_rate']->value_numeric ?? '-' }} bpm</strong></div>
                        <div class="p-3 rounded-xl bg-slate-50 border border-slate-200"><span class="text-slate-600 block">Frekuensi Napas</span><strong>{{ $objectivesMap['respiratory_rate']->value_numeric ?? '-' }} rpm</strong></div>
                    </div>
                    <div class="grid md:grid-cols-2 gap-2 text-xs">
                        @foreach($record->objectives->filter(fn ($o) => str_starts_with($o->parameter_code, 'sys_')) as $sys)
                            <div class="p-2.5 rounded-lg bg-slate-50 border border-slate-200 flex items-center justify-between gap-2">
                                <div>
                                    <span class="font-semibold text-slate-800">{{ $sys->parameter_name }}</span>
                                    @if($sys->notes) <div class="text-[11px] text-slate-600">{{ $sys->notes }}</div> @endif
                                </div>
                                <span class="px-2 py-0.5 rounded text-[11px] font-bold {{ $sys->finding === 'normal' ? 'bg-emerald-100 text-emerald-900' : 'bg-amber-100 text-amber-900' }}">{{ ucfirst($sys->finding) }}</span>
                            </div>
                        @endforeach
                    </div>
                </div>

                <!-- A: Assessment -->
                <div class="space-y-3">
                    <h2 class="font-outfit font-bold text-slate-900 text-base border-b border-slate-200 pb-2">A. Assessment (Diagnosis)</h2>
                    @if($primaryDiag)
                        <div class="p-4 rounded-xl bg-teal-50/60 border border-teal-200 text-xs space-y-1">
                            <div class="font-bold text-sm text-teal-950">{{ $primaryDiag->diagnosis_name }}</div>
                            <div class="text-slate-700">Kepastian: <strong>{{ ucfirst($primaryDiag->certainty) }}</strong> &bull; Keparahan: <strong>{{ ucfirst($primaryDiag->severity) }}</strong></div>
                            @if($primaryDiag->clinical_reasoning)
                                <div class="text-slate-700 italic">{{ $primaryDiag->clinical_reasoning }}</div>
                            @endif
                        </div>
                    @endif
                </div>

                <!-- P: Plan & Prescriptions -->
                <div class="space-y-4">
                    <h2 class="font-outfit font-bold text-slate-900 text-base border-b border-slate-200 pb-2">P. Plan, Tindakan &amp; Resep Elektronik</h2>

                    @if($record->plans->whereNotNull('vet_service_id')->isNotEmpty())
                        <div class="p-4 rounded-xl bg-slate-50 border border-slate-200 text-xs space-y-2">
                            <div class="font-bold text-slate-800">Tindakan / Layanan Klinik Tercatat:</div>
                            @foreach($record->plans->whereNotNull('vet_service_id') as $plan)
                                <div class="flex justify-between">
                                    <span>{{ $plan->description }}</span>
                                    @if($membership->isOwner() && $plan->fee_amount !== null)
                                        <strong>Rp {{ number_format((float) $plan->fee_amount, 0, ',', '.') }}</strong>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    @endif

                    @if($record->treatment_notes)
                        <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200 text-xs text-slate-800">
                            <strong>Catatan Tindakan Medis:</strong> {{ $record->treatment_notes }}
                        </div>
                    @endif

                    @foreach($record->prescriptions as $rx)
                        <div class="rounded-xl border border-teal-200 overflow-hidden text-xs">
                            <div class="bg-teal-50 px-4 py-2 border-b border-teal-200 flex items-center justify-between">
                                <span class="font-mono font-bold text-teal-950">Rx {{ $rx->prescription_number }} ({{ $rx->type_label }})</span>
                                <span class="font-bold text-teal-900">{{ strtoupper($rx->status) }}</span>
                            </div>
                            <div class="p-4 bg-white divide-y divide-slate-100">
                                @if($rx->isManual())
                                    <div>Resep Manual pada blanko fisik. {{ $rx->notes }}</div>
                                @else
                                    @forelse($rx->items as $item)
                                        <div class="py-2 first:pt-0 last:pb-0">
                                            <div class="font-bold text-slate-900">{{ $item->is_racikan ? ('Racikan: ' . ($item->racikan_name ?: $item->medicine_name_snapshot)) : $item->medicine_name_snapshot }}</div>
                                            @if($item->is_racikan && $item->composition)
                                                <div class="text-slate-700">Komposisi: {{ $item->composition }}</div>
                                            @endif
                                            <div class="text-slate-600">
                                                @if(!$item->is_racikan) Dosis: {{ $item->dose_value }} {{ $item->dose_unit }} &bull; @endif
                                                {{ $item->frequency_value }} &bull; {{ $item->duration_value }} &bull; Qty: {{ (int) round((float) $item->quantity_value) }} {{ $item->quantity_unit }}
                                            </div>
                                            <div class="text-slate-700 italic">{{ $item->usage_instructions }}</div>
                                        </div>
                                    @empty
                                        <div class="text-slate-600">Belum ada item obat.</div>
                                    @endforelse
                                @endif
                            </div>
                        </div>
                    @endforeach

                    <div class="grid md:grid-cols-2 gap-4 text-xs">
                        <div class="p-4 rounded-xl bg-emerald-50 border border-emerald-200">
                            <div class="font-bold text-emerald-950 mb-1">Instruksi Perawatan di Rumah</div>
                            <div class="text-slate-800">{{ $advices['home_care']->instruction ?? ($record->recommendation ?: '-') }}</div>
                        </div>
                        <div class="p-4 rounded-xl bg-rose-50 border border-rose-200">
                            <div class="font-bold text-rose-950 mb-1">Tanda Bahaya (Red Flags)</div>
                            <div class="text-slate-800">{{ $advices['warning_sign']->instruction ?? '-' }}</div>
                        </div>
                    </div>

                    @if($followup && $followup->scheduled_at)
                        <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200 text-xs text-slate-800">
                            <strong>Jadwal Kontrol Ulang:</strong> {{ $followup->scheduled_at->format('d M Y') }} &bull; {{ $followup->reason }}
                        </div>
                    @endif
                </div>

                <!-- Audit Trail -->
                @if($record->auditLogs->isNotEmpty())
                    <div class="space-y-2 pt-4 border-t border-slate-200 text-xs">
                        <div class="font-bold uppercase tracking-wider text-slate-600">Rekam Jejak Audit</div>
                        <div class="space-y-1.5">
                            @foreach($record->auditLogs as $log)
                                <div class="text-slate-700">
                                    <span class="font-mono text-slate-600">[{{ $log->occurred_at?->format('d/m/Y H:i') }}]</span>
                                    <strong>{{ $log->actor?->name ?? 'Sistem' }}</strong>: {{ $log->reason }}
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endif
            </div>
        </div>

        <!-- Modal Amendemen -->
        <div x-show="showAmendModal" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/60" role="dialog" aria-modal="true">
            <form method="POST" action="{{ route('vetmu.medical-records.amend', $record) }}" class="bg-white rounded-2xl max-w-lg w-full p-6 space-y-4 border border-slate-200">
                @csrf
                <div class="flex items-center justify-between">
                    <h3 class="font-outfit font-bold text-lg text-slate-900">Buat Amendemen Rekam Medis</h3>
                    <button type="button" @click="showAmendModal = false" class="text-xs font-bold text-slate-700 px-2 py-1">Tutup</button>
                </div>
                <div>
                    <label class="form-label">Alasan Amendemen (min. 10 karakter) *</label>
                    <input type="text" name="amendment_reason" required minlength="10" class="form-input text-xs">
                </div>
                <div>
                    <label class="form-label">Catatan Tindakan / Terapi Diperbarui *</label>
                    <textarea name="amended_notes" rows="3" required class="form-input text-xs">{{ $record->treatment_notes }}</textarea>
                </div>
                <div class="flex justify-end gap-2">
                    <button type="button" @click="showAmendModal = false" class="button-secondary text-xs">Batal</button>
                    <button type="submit" class="button-primary text-xs">Simpan Amendemen</button>
                </div>
            </form>
        </div>
    </div>
</x-vetmu-layout>
