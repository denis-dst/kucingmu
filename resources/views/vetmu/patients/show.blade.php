<x-vetmu-layout>
    <div class="py-6 sm:py-8 max-w-5xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <div>
                <a href="{{ route('vetmu.patients.index') }}" class="text-xs font-bold text-teal-800 hover:underline">&larr; Daftar Pasien</a>
                <h1 class="font-outfit text-2xl font-bold text-slate-900 mt-1">{{ $patient->name }} ({{ $patient->species_label }})</h1>
                <div class="text-xs text-slate-600 font-mono">{{ $patient->patient_code }}</div>
            </div>
            @if(!$clinic->isReadOnly() && $vetMembership->canEditSoap())
                <a href="{{ route('vetmu.medical-records.create', ['patient_id' => $patient->id]) }}" class="button-primary min-h-[44px] text-xs">
                    + Mulai Pemeriksaan SOAP
                </a>
            @endif
        </div>

        <div class="grid md:grid-cols-2 gap-6">
            <div class="bg-white rounded-2xl border border-slate-200 p-5 space-y-2 text-xs text-slate-700">
                <h2 class="font-outfit text-base font-bold text-slate-900">Identitas Hewan & Pemilik</h2>
                <div>Spesies / Ras: <strong>{{ $patient->species_label }} / {{ $patient->breed ?: '-' }}</strong></div>
                <div>Kelamin / Usia: <strong>{{ $patient->gender_label }} / {{ $patient->age_text }}</strong></div>
                <div>Warna: <strong>{{ $patient->color ?: '-' }}</strong></div>
                <div>Alergi: <strong>{{ $patient->allergies ?: 'Tidak tercatat' }}</strong></div>
                <div>Riwayat Vaksin: <strong>{{ $patient->vaccine_history ?: 'Tidak tercatat' }}</strong></div>
                <div class="pt-2 border-t border-slate-100">
                    Pemilik: <strong class="text-slate-900">{{ $patient->client?->name ?? '-' }}</strong> ({{ $patient->client?->phone ?: '-' }})
                </div>
            </div>

            <!-- Bundling Premium: Tautan ke Member / KTAKuMu -->
            <div class="bg-white rounded-2xl border border-slate-200 p-5 space-y-3 text-xs">
                <h2 class="font-outfit text-base font-bold text-slate-900">Tautan Ekosistem KucingMu (KTAKuMu)</h2>
                @if($patient->linked_cat_id && $patient->linkedCat)
                    <div class="p-3 rounded-xl bg-teal-50 border border-teal-200 text-teal-950 space-y-1">
                        <div>Terhubung ke: <strong>{{ $patient->linkedCat->name }}</strong> (<span class="font-mono">{{ $patient->linkedCat->unique_code }}</span>)</div>
                        <div>Pemilik Akun KucingMu: <strong>{{ $patient->linkedCat->owner?->name }}</strong></div>
                    </div>
                    @if($canLinkKtakumu && !$clinic->isReadOnly())
                        <form method="POST" action="{{ route('vetmu.patients.unlink-ktakumu', $patient) }}">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn-action-danger">Lepas Tautan KTAKuMu</button>
                        </form>
                    @endif
                @elseif($canLinkKtakumu && !$clinic->isReadOnly())
                    <p class="text-slate-600">Masukkan kode KTAKuMu jika pemilik pasien adalah Member KucingMu agar hasil pemeriksaan SOAP klinik tampil di akun Member pemiliknya.</p>
                    <form method="POST" action="{{ route('vetmu.patients.link-ktakumu', $patient) }}" class="flex gap-2">
                        @csrf
                        <input type="text" name="ktakumu_code" required placeholder="Kode KTAKuMu..." class="form-input text-xs font-mono flex-1">
                        <button type="submit" class="button-primary text-xs min-h-[40px]">Tautkan</button>
                    </form>
                @else
                    <div class="p-3 rounded-xl bg-slate-50 border border-slate-200 text-slate-600">
                        Tautan pasien ke Member KucingMu merupakan fitur opsional pada paket Premium yang mengaktifkannya.
                    </div>
                @endif
            </div>
        </div>

        <!-- Riwayat SOAP di Klinik Ini -->
        <div class="bg-white rounded-2xl border border-slate-200 p-6 space-y-4">
            <h2 class="font-outfit text-lg font-bold text-slate-900">Riwayat Pemeriksaan SOAP ({{ $records->count() }})</h2>
            @if($records->isEmpty())
                <div class="py-8 text-center text-xs text-slate-600">Pasien ini belum memiliki catatan pemeriksaan SOAP di klinik ini.</div>
            @else
                <div class="divide-y divide-slate-200">
                    @foreach($records as $rec)
                        <div class="py-3 flex flex-col sm:flex-row sm:items-center justify-between gap-3 text-xs">
                            <div>
                                <div class="font-mono font-bold text-slate-900">{{ $rec->record_number }}</div>
                                <div class="text-slate-700 mt-0.5">
                                    Diagnosis: <strong>{{ $rec->primaryDiagnosis?->diagnosis_name ?? $rec->status_label }}</strong> &bull;
                                    Dokter: {{ $rec->doctor?->name ?? '-' }} &bull;
                                    {{ $rec->created_at->format('d M Y H:i') }}
                                </div>
                            </div>
                            <div class="flex items-center gap-2 shrink-0">
                                <span class="px-2 py-0.5 rounded text-[11px] font-bold {{ $rec->status_badge_class }}">{{ $rec->status_label }}</span>
                                <a href="{{ route('vetmu.medical-records.show', $rec) }}" class="btn-action-secondary">Lihat SOAP</a>
                                @if(!$rec->isCompleted() && !$clinic->isReadOnly() && $vetMembership->canEditSoap())
                                    <a href="{{ route('vetmu.medical-records.examine', $rec) }}" class="btn-action-primary">Lanjutkan</a>
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>
    </div>
</x-vetmu-layout>
