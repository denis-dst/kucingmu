<x-vetmu-layout>
    @php
        $subj = $record->subjective;
        $primaryDiag = $record->primaryDiagnosis;
        $activeRx = $record->prescriptions()->where('status', 'draft')->first() ?: $record->prescriptions()->first();
        $advices = $record->advices->keyBy('category');
        $followup = $record->followups->first();
        $objectivesMap = $record->objectives->keyBy('parameter_code');
        $selectedServiceIds = $record->plans->pluck('vet_service_id')->filter()->values()->all();

        $getSys = function ($code) use ($objectivesMap) {
            $key = "sys_{$code}";
            return [
                'status' => $objectivesMap[$key]->value_text ?? 'normal',
                'notes' => $objectivesMap[$key]->notes ?? '',
            ];
        };
    @endphp

    <div class="py-6 px-4 sm:px-6 lg:px-8 max-w-7xl mx-auto space-y-6"
        x-data="{
            currentStep: {{ $activeStep ?: 1 }},
            rxMode: '{{ $activeRx ? $activeRx->prescription_type : 'regular' }}',
            selectedServices: {{ json_encode(array_map('strval', $selectedServiceIds)) }},
            serviceSyncStatus: '',
            syncSelectedServices() {
                this.serviceSyncStatus = 'Menyimpan ke draf tagihan...';
                fetch('{{ route('vetmu.medical-records.sync-services', $record) }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}'
                    },
                    body: JSON.stringify({ service_ids: this.selectedServices })
                })
                .then(r => r.ok ? r.json() : null)
                .then(data => {
                    this.serviceSyncStatus = data ? ('Tersimpan (' + data.count + ' tindakan)') : '';
                })
                .catch(() => { this.serviceSyncStatus = ''; });
            },
            setStep(step) {
                this.currentStep = step;
                const url = new URL(window.location.href);
                url.searchParams.set('step', step);
                window.history.replaceState({}, '', url.toString());
                fetch('{{ route('vetmu.medical-records.touch-step', $record) }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}'
                    },
                    body: JSON.stringify({ step: step })
                }).catch(() => {});
            },
            showHistoryModal: false,
            showCopyModal: false,
            copyTypeFilter: 'all',
            copySearch: '',
            copyablePrescriptions: {{ json_encode($copyablePrescriptionsData ?? []) }},
            openCopyModal(filterType = 'all') {
                this.copyTypeFilter = filterType;
                this.copySearch = '';
                this.showCopyModal = true;
            },
            get filteredCopyablePrescriptions() {
                const search = (this.copySearch || '').trim().toLowerCase();
                return this.copyablePrescriptions.filter(rx => {
                    const matchesType = this.copyTypeFilter === 'all'
                        || (this.copyTypeFilter === 'regular' && (rx.type === 'regular' || rx.items.some(i => !i.is_racikan)))
                        || (this.copyTypeFilter === 'compounded' && (rx.type === 'compounded' || rx.items.some(i => i.is_racikan)));
                    const matchesSearch = !search || (rx.search_text && rx.search_text.includes(search));
                    return matchesType && matchesSearch;
                });
            },
            rxMedicineSearch: '',
            selectedRxMedId: '',
            racikanBaseMedId: '',
            medicinesList: {{ json_encode($medicinesCatalog ?? [], JSON_HEX_APOS | JSON_HEX_AMP) }},
            get filteredClinicMedicines() {
                const q = (this.rxMedicineSearch || '').trim().toLowerCase();
                if (!q) return this.medicinesList;
                return this.medicinesList.filter(m => (m.search_text || m.name.toLowerCase()).includes(q));
            },
            get selectedRxMed() {
                return this.medicinesList.find(m => String(m.vet_medicine_id) === String(this.selectedRxMedId)) || null;
            },
            formatRupiah(n) {
                return 'Rp ' + Number(n || 0).toLocaleString('id-ID');
            },
            secondaryDiagnoses: {{ json_encode($record->diagnoses()->where('is_primary', false)->get()->map(fn($d) => ['name' => $d->diagnosis_name, 'certainty' => $d->certainty, 'severity' => $d->severity, 'notes' => $d->clinical_reasoning])->values(), JSON_HEX_APOS | JSON_HEX_AMP) }},
            addSecondaryDiagnosis() {
                this.secondaryDiagnoses.push({ name: '', certainty: 'provisional', severity: 'moderate', notes: '' });
            },
            removeSecondaryDiagnosis(idx) {
                this.secondaryDiagnoses.splice(idx, 1);
            },
            selectMedicineById(id) {
                this.selectedRxMedId = String(id || '');
                const med = this.selectedRxMed;
                const nameEl = document.getElementById('rx_medicine_name');
                const medIdEl = document.getElementById('rx_medicine_id');
                const dosageEl = document.getElementById('rx_dosage_form');
                const doseUnitEl = document.getElementById('rx_dose_unit');
                const qtyUnitEl = document.getElementById('rx_quantity_unit');
                const activeEl = document.getElementById('rx_active_ingredient');
                const concValEl = document.getElementById('rx_concentration_value');
                const concUnitEl = document.getElementById('rx_concentration_unit');

                if (!med) {
                    if (nameEl) nameEl.value = '';
                    if (medIdEl) medIdEl.value = '';
                    if (activeEl) activeEl.value = '';
                    if (concValEl) concValEl.value = '';
                    if (concUnitEl) concUnitEl.value = '';
                    return;
                }

                if (nameEl) nameEl.value = med.name;
                if (medIdEl) medIdEl.value = med.id || '';
                if (dosageEl) {
                    const formVal = med.dosage_form || 'tablet';
                    if (!Array.from(dosageEl.options).some(o => o.value === formVal)) {
                        dosageEl.add(new Option(formVal, formVal));
                    }
                    dosageEl.value = formVal;
                }
                const unitVal = med.unit || med.dosage_form || 'tablet';
                if (doseUnitEl) doseUnitEl.value = unitVal;
                if (qtyUnitEl) qtyUnitEl.value = unitVal;
                if (activeEl) activeEl.value = med.active_ingredient || '';
                if (concValEl) concValEl.value = med.concentration_value || '';
                if (concUnitEl) concUnitEl.value = med.concentration_unit || '';
            },
            appendClinicMedToComposition() {
                const med = this.medicinesList.find(m => String(m.vet_medicine_id) === String(this.racikanBaseMedId));
                const textarea = document.getElementById('rx_racikan_composition');
                if (!med || !textarea) return;
                const conc = med.concentration_value ? (' ' + med.concentration_value + (med.concentration_unit || '')) : '';
                const line = med.name + conc + ' (' + (med.dosage_form || 'tablet') + ')';
                textarea.value = textarea.value.trim() ? (textarea.value.trimEnd() + '\n' + line) : line;
            }
        }" @keydown.escape.window="showHistoryModal = false; showCopyModal = false">

        <!-- Breadcrumb & Top Bar -->
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <div class="flex items-center gap-2 text-xs text-slate-600 flex-wrap">
                <a href="{{ route('vetmu.medical-records.index') }}" class="hover:text-teal-800 font-semibold">Rekam Medis</a>
                <span>&bull;</span>
                <span class="font-mono text-slate-900 font-bold">{{ $record->record_number }}</span>
                <span>&bull;</span>
                <span class="px-2 py-0.5 rounded text-[11px] font-bold {{ $record->status_badge_class }}">{{ $record->status_label }}</span>
            </div>

            <div class="flex items-center gap-2.5">
                <button type="button" @click="showHistoryModal = true" class="button-secondary min-h-[40px] text-xs px-3 py-1.5">
                    Riwayat Pasien ({{ $previousRecords->count() }})
                </button>
                <a href="{{ route('vetmu.medical-records.show', $record) }}" class="button-secondary min-h-[40px] text-xs px-3 py-1.5">
                    Tinjau Utuh &rarr;
                </a>
            </div>
        </div>

        <!-- Patient Header Card -->
        <div class="bg-white rounded-2xl border border-slate-200 p-5 shadow-xs">
            <div class="flex flex-col md:flex-row md:items-center justify-between gap-5">
                <div class="flex items-center gap-4">
                    <div class="w-14 h-14 rounded-2xl bg-teal-800 text-white font-bold text-xl flex items-center justify-center shrink-0">
                        {{ strtoupper(substr($record->patient_name, 0, 1)) }}
                    </div>
                    <div>
                        <div class="flex items-center gap-2 flex-wrap">
                            <h1 class="font-outfit text-xl font-bold text-slate-900">{{ $record->patient_name }}</h1>
                            <span class="px-2 py-0.5 rounded bg-teal-50 border border-teal-200 text-teal-900 text-xs font-bold">{{ $record->patient_species_label }}</span>
                            @if($record->patient_code)
                                <span class="px-2 py-0.5 rounded bg-slate-100 text-slate-800 text-xs font-mono font-bold">{{ $record->patient_code }}</span>
                            @endif
                            <span class="px-2 py-0.5 rounded bg-slate-100 text-slate-700 text-xs font-medium">{{ $record->service_type_label }}</span>
                        </div>
                        <p class="text-xs text-slate-600 mt-1">
                            Ras: <strong class="text-slate-800">{{ $record->patient_breed }}</strong> &bull;
                            Kelamin: <strong class="text-slate-800">{{ $record->patient_gender_label }}</strong> &bull;
                            Berat: <strong class="text-slate-800">{{ $record->weight > 0 ? $record->weight . ' kg' : 'Belum diukur' }}</strong>
                        </p>
                        <p class="text-xs text-slate-600 mt-0.5">
                            Pemilik: <strong class="text-slate-900">{{ $record->owner_name }}</strong>
                            (Telp: <span class="text-slate-800">{{ $record->owner_phone }}</span>)
                        </p>
                    </div>
                </div>

                <div class="text-left md:text-right border-t md:border-t-0 md:border-l border-slate-200 pt-3 md:pt-0 md:pl-5 shrink-0 text-xs text-slate-600 space-y-1">
                    <div>No. RM: <span class="font-mono font-bold text-slate-900">{{ $record->record_number }}</span></div>
                    <div>Dokter: <span class="font-semibold text-slate-900">{{ $record->doctor?->name ?? Auth::user()->name }}</span></div>
                    <div>Mulai: <span class="text-slate-800">{{ $record->created_at->format('d M Y, H:i') }}</span></div>
                </div>
            </div>
        </div>

        @if($errors->any())
            <div class="p-4 rounded-xl bg-rose-50 border border-rose-200 text-rose-950 text-xs space-y-1">
                <div class="font-bold">Periksa kembali isian formulir:</div>
                @foreach($errors->all() as $err)
                    <div>&bull; {{ $err }}</div>
                @endforeach
            </div>
        @endif

        <!-- Stepper Navigation Bar (5 Steps Identical) -->
        <div class="bg-white rounded-xl border border-slate-200 p-1.5 overflow-x-auto">
            <nav class="grid grid-cols-5 min-w-[600px] gap-1.5" aria-label="Langkah Pemeriksaan SOAP">
                @foreach([1 => ['S', '1. Subjective'], 2 => ['O', '2. Objective'], 3 => ['A', '3. Assessment'], 4 => ['P', '4. Plan & Resep'], 5 => ['✓', '5. Review']] as $sNum => $sInfo)
                    <button type="button" @click="setStep({{ $sNum }})"
                        :class="currentStep === {{ $sNum }} ? 'bg-teal-700 text-white font-bold shadow-xs' : 'text-slate-700 hover:bg-slate-100 font-medium'"
                        class="min-h-[44px] py-2 px-3 rounded-lg text-xs flex items-center justify-center gap-2 transition cursor-pointer">
                        <span class="w-5 h-5 rounded-full flex items-center justify-center text-[10px] font-bold shrink-0"
                            :class="currentStep === {{ $sNum }} ? 'bg-white text-teal-800' : 'bg-slate-200 text-slate-800'">{{ $sInfo[0] }}</span>
                        <span class="whitespace-nowrap">{{ $sInfo[1] }}</span>
                    </button>
                @endforeach
            </nav>
        </div>

        <!-- STEP 1: SUBJECTIVE -->
        <div x-show="currentStep === 1" x-cloak>
            <div class="bg-white rounded-2xl border border-slate-200 p-6 md:p-8 space-y-6">
                <div class="border-b border-slate-100 pb-4">
                    <span class="text-[11px] font-bold uppercase tracking-wider text-teal-800">Langkah 1 dari 5</span>
                    <h2 class="font-outfit text-xl font-bold text-slate-900">Subjective (Anamnesa Pasien)</h2>
                    <p class="text-xs text-slate-600 mt-0.5">Catat keluhan utama pemilik, onset, fungsi fisiologis harian, serta klarifikasi dokter.</p>
                </div>

                <form method="POST" action="{{ route('vetmu.medical-records.save-step', ['record' => $record->id, 'step' => 'subjective']) }}" class="space-y-6">
                    @csrf
                    <div>
                        <label class="form-label">Keluhan Utama Pemilik (Chief Complaint) *</label>
                        <textarea name="member_complaint" rows="3" required class="form-input text-sm">{{ old('member_complaint', $subj->member_complaint ?? $record->chief_complaint) }}</textarea>
                    </div>

                    <div class="grid md:grid-cols-2 gap-4">
                        <div>
                            <label class="form-label">Onset Gejala (Kapan Mulai Tampak)</label>
                            <input type="text" name="symptom_onset" value="{{ old('symptom_onset', $subj->symptom_onset ?? '2 hari yang lalu') }}" class="form-input text-sm">
                        </div>
                        <div>
                            <label class="form-label">Perkembangan Gejala (Progression)</label>
                            <input type="text" name="symptom_history" value="{{ old('symptom_history', $subj->symptom_history ?? '') }}" class="form-input text-sm">
                        </div>
                    </div>

                    <div class="p-4 rounded-xl bg-slate-50 border border-slate-200 space-y-4">
                        <span class="block text-xs font-bold uppercase tracking-wider text-slate-700">Fungsi Fisiologis Harian</span>
                        <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
                            <div>
                                <label class="block text-xs font-semibold text-slate-700 mb-1">Nafsu Makan</label>
                                <select name="appetite_history" class="form-input text-xs">
                                    @foreach(['Normal', 'Menurun', 'Anoreksia (Tidak Mau Makan)', 'Meningkat (Polifagia)'] as $opt)
                                        <option value="{{ $opt }}" {{ ($subj->appetite_history ?? '') === $opt ? 'selected' : '' }}>{{ $opt }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-slate-700 mb-1">Pola Minum</label>
                                <select name="drinking_history" class="form-input text-xs">
                                    @foreach(['Normal', 'Menurun', 'Meningkat (Polidipsia)'] as $opt)
                                        <option value="{{ $opt }}" {{ ($subj->drinking_history ?? '') === $opt ? 'selected' : '' }}>{{ $opt }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-slate-700 mb-1">Buang Air Kecil (BAK)</label>
                                <select name="urination_history" class="form-input text-xs">
                                    @foreach(['Normal', 'Sakit / Mengedan (Disuria)', 'Berdarah (Hematuria)', 'Tidak Kencing (Anuria / Blok)'] as $opt)
                                        <option value="{{ $opt }}" {{ ($subj->urination_history ?? '') === $opt ? 'selected' : '' }}>{{ $opt }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-slate-700 mb-1">Buang Air Besar (BAB)</label>
                                <select name="defecation_history" class="form-input text-xs">
                                    @foreach(['Normal', 'Lembek / Diare Ringan', 'Diare Cair / Masif', 'Diare Berdarah / Lendir', 'Konstipasi / Sembelit'] as $opt)
                                        <option value="{{ $opt }}" {{ ($subj->defecation_history ?? '') === $opt ? 'selected' : '' }}>{{ $opt }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                    </div>

                    <div class="grid md:grid-cols-3 gap-4">
                        <div>
                            <label class="form-label">Riwayat Pengobatan Terakhir</label>
                            <input type="text" name="medication_history" value="{{ old('medication_history', $subj->medication_history ?? '') }}" class="form-input text-xs">
                        </div>
                        <div>
                            <label class="form-label">Riwayat Alergi Diketahui</label>
                            <input type="text" name="allergy_history" value="{{ old('allergy_history', $subj->allergy_history ?? $record->vetPatient?->allergies) }}" class="form-input text-xs">
                        </div>
                        <div>
                            <label class="form-label">Status Vaksinasi</label>
                            <input type="text" name="vaccination_history" value="{{ old('vaccination_history', $subj->vaccination_history ?? $record->vetPatient?->vaccine_history) }}" class="form-input text-xs">
                        </div>
                    </div>

                    <div>
                        <label class="form-label">Klarifikasi Dokter Saat Konsultasi</label>
                        <textarea name="doctor_clarification" rows="2" class="form-input text-sm">{{ old('doctor_clarification', $subj->doctor_clarification ?? '') }}</textarea>
                    </div>

                    <div class="pt-4 border-t border-slate-100 flex justify-end">
                        <button type="submit" class="button-primary min-h-[44px] text-xs">Simpan &amp; Lanjut ke Step 2 (Objective) &rarr;</button>
                    </div>
                </form>
            </div>
        </div>

        <!-- STEP 2: OBJECTIVE -->
        <div x-show="currentStep === 2" x-cloak>
            <div class="bg-white rounded-2xl border border-slate-200 p-6 md:p-8 space-y-6">
                <div class="border-b border-slate-100 pb-4">
                    <span class="text-[11px] font-bold uppercase tracking-wider text-teal-800">Langkah 2 dari 5</span>
                    <h2 class="font-outfit text-xl font-bold text-slate-900">Objective (Pemeriksaan Fisik &amp; Parameter)</h2>
                    <p class="text-xs text-slate-600 mt-0.5">Catat tanda vital dan evaluasi sistem organ pasien secara sistematis.</p>
                </div>

                <form method="POST" action="{{ route('vetmu.medical-records.save-step', ['record' => $record->id, 'step' => 'objective']) }}" class="space-y-6">
                    @csrf
                    <div class="p-5 rounded-2xl bg-teal-50/60 border border-teal-200 space-y-4">
                        <span class="block text-xs font-bold uppercase tracking-wider text-teal-900">1. Tanda-Tanda Vital (Vital Signs)</span>
                        <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
                            <div>
                                <label class="form-label">Berat Badan (Kg) *</label>
                                <input type="number" step="0.01" min="0.05" max="150" name="weight" value="{{ old('weight', $record->weight > 0 ? $record->weight : '') }}" required class="form-input text-sm font-semibold" placeholder="e.g. 3.45">
                            </div>
                            <div>
                                <label class="form-label">Suhu Rektal (°C) *</label>
                                <input type="number" step="0.1" min="30" max="45" name="temperature" value="{{ old('temperature', $record->temperature > 0 ? $record->temperature : '') }}" required class="form-input text-sm font-semibold" placeholder="e.g. 38.6">
                            </div>
                            <div>
                                <label class="form-label">Denyut Jantung (HR bpm)</label>
                                <input type="number" name="heart_rate" value="{{ old('heart_rate', $objectivesMap['heart_rate']->value_numeric ?? '') }}" class="form-input text-sm">
                            </div>
                            <div>
                                <label class="form-label">Frekuensi Napas (RR rpm)</label>
                                <input type="number" name="respiratory_rate" value="{{ old('respiratory_rate', $objectivesMap['respiratory_rate']->value_numeric ?? '') }}" class="form-input text-sm">
                            </div>
                        </div>

                        <div class="grid grid-cols-2 md:grid-cols-4 gap-4 pt-2 border-t border-teal-200">
                            <div>
                                <label class="form-label">Kondisi Umum *</label>
                                <select name="general_condition" required class="form-input text-xs">
                                    @foreach(['Sehat & Aktif', 'Lemas / Dehidrasi', 'Demam / Febris', 'Sakit Sedang', 'Kritis / Darurat'] as $gc)
                                        <option value="{{ $gc }}" {{ old('general_condition', $record->general_condition) === $gc ? 'selected' : '' }}>{{ $gc }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label class="form-label">BCS (Body Condition)</label>
                                <select name="body_condition_score" class="form-input text-xs">
                                    @foreach(['5/9 (Ideal)', '3/9 (Underweight)', '1/9 (Emaciated)', '7/9 (Overweight)', '9/9 (Obese)'] as $bcs)
                                        <option value="{{ $bcs }}" {{ ($objectivesMap['bcs']->value_text ?? '') === $bcs ? 'selected' : '' }}>{{ $bcs }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label class="form-label">Selaput Lendir (Mukosa)</label>
                                <select name="mucous_membrane" class="form-input text-xs">
                                    @foreach(['Pink & Lembab', 'Pucat (Anemis)', 'Kuning (Ikterik)', 'Kongesti (Merah Gelap)'] as $muk)
                                        <option value="{{ $muk }}" {{ ($objectivesMap['mucous_membrane']->value_text ?? '') === $muk ? 'selected' : '' }}>{{ $muk }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label class="form-label">CRT</label>
                                <select name="crt" class="form-input text-xs">
                                    <option value="< 2 detik (Normal)" {{ ($objectivesMap['crt']->value_text ?? '') === '< 2 detik (Normal)' ? 'selected' : '' }}>&lt; 2 detik (Normal)</option>
                                    <option value="> 2 detik (Lambat)" {{ ($objectivesMap['crt']->value_text ?? '') === '> 2 detik (Lambat)' ? 'selected' : '' }}>&gt; 2 detik (Lambat)</option>
                                </select>
                            </div>
                        </div>
                    </div>

                    <div class="space-y-4">
                        <span class="block text-xs font-bold uppercase tracking-wider text-slate-700">2. Pemeriksaan Fisik Sistem Organ</span>
                        <div class="grid md:grid-cols-2 gap-4">
                            @php
                                $sysList = [
                                    'eyes' => 'Mata (Ophthalmology)',
                                    'ears' => 'Telinga (Otic)',
                                    'oral_teeth' => 'Mulut & Gigi (Oral Cavity)',
                                    'skin_coat' => 'Kulit & Rambut (Dermatology)',
                                    'musculoskeletal' => 'Muskuloskeletal & Gerak',
                                    'thoracic_lung' => 'Toraks & Paru (Auskultasi)',
                                    'abdominal_digestive' => 'Abdomen & Palpasi Perut',
                                    'lymph_nodes' => 'Kelenjar Limfonodus',
                                ];
                            @endphp
                            @foreach($sysList as $sysCode => $sysTitle)
                                @php $cur = $getSys($sysCode); @endphp
                                <div class="p-3.5 rounded-xl border border-slate-200 bg-slate-50 space-y-2">
                                    <div class="flex items-center justify-between gap-2">
                                        <span class="text-xs font-bold text-slate-800">{{ $sysTitle }}</span>
                                        <select name="systems[{{ $sysCode }}][status]" class="text-xs rounded-lg border-slate-300 py-1 px-2 bg-white">
                                            <option value="normal" {{ $cur['status'] === 'normal' ? 'selected' : '' }}>Normal</option>
                                            <option value="abnormal" {{ $cur['status'] === 'abnormal' ? 'selected' : '' }}>Abnormal</option>
                                            <option value="not_examined" {{ $cur['status'] === 'not_examined' ? 'selected' : '' }}>Tidak Diperiksa</option>
                                        </select>
                                    </div>
                                    <input type="text" name="systems[{{ $sysCode }}][notes]" value="{{ $cur['notes'] }}" placeholder="Catatan temuan..." class="form-input text-xs py-1.5 bg-white">
                                </div>
                            @endforeach
                        </div>
                    </div>

                    <div class="p-4 rounded-xl bg-slate-50 border border-slate-200 space-y-2">
                        <span class="block text-xs font-bold uppercase tracking-wider text-slate-700">3. Tindakan Rutin di Tempat (Opsional)</span>
                        <div class="flex flex-wrap gap-6 text-xs font-semibold text-slate-800">
                            <label class="inline-flex items-center gap-2 cursor-pointer">
                                <input type="checkbox" name="deworming_given" value="1" {{ $record->deworming_given ? 'checked' : '' }} class="rounded text-teal-700">
                                <span>Obat Cacing (Deworming)</span>
                            </label>
                            <label class="inline-flex items-center gap-2 cursor-pointer">
                                <input type="checkbox" name="anti_flea_given" value="1" {{ $record->anti_flea_given ? 'checked' : '' }} class="rounded text-teal-700">
                                <span>Anti-Kutu (Anti-Flea)</span>
                            </label>
                            <label class="inline-flex items-center gap-2 cursor-pointer">
                                <input type="checkbox" name="supplement_given" value="1" {{ $record->supplement_given ? 'checked' : '' }} class="rounded text-teal-700">
                                <span>Vitamin / Suplemen</span>
                            </label>
                        </div>
                    </div>

                    <div class="pt-4 border-t border-slate-100 flex items-center justify-between gap-3">
                        <button type="button" @click="setStep(1)" class="button-secondary min-h-[44px] text-xs">&larr; Kembali ke Step 1</button>
                        <button type="submit" class="button-primary min-h-[44px] text-xs">Simpan &amp; Lanjut ke Step 3 &rarr;</button>
                    </div>
                </form>
            </div>
        </div>

        <!-- STEP 3: ASSESSMENT -->
        <div x-show="currentStep === 3" x-cloak>
            <div class="bg-white rounded-2xl border border-slate-200 p-6 md:p-8 space-y-6">
                <div class="border-b border-slate-100 pb-4">
                    <span class="text-[11px] font-bold uppercase tracking-wider text-teal-800">Langkah 3 dari 5</span>
                    <h2 class="font-outfit text-xl font-bold text-slate-900">Assessment (Diagnosis &amp; Evaluasi Klinis)</h2>
                </div>

                <form method="POST" action="{{ route('vetmu.medical-records.save-step', ['record' => $record->id, 'step' => 'assessment']) }}" class="space-y-6">
                    @csrf
                    <div class="p-5 rounded-2xl bg-teal-50/50 border border-teal-200 space-y-4">
                        <span class="block text-xs font-bold uppercase tracking-wider text-teal-900">Diagnosis Utama *</span>
                        <div class="grid md:grid-cols-3 gap-4">
                            <div class="md:col-span-2">
                                <label class="form-label">Nama Diagnosis / Penyakit Utama *</label>
                                <input type="text" name="primary_diagnosis" required value="{{ old('primary_diagnosis', $primaryDiag->diagnosis_name ?? '') }}" class="form-input text-sm font-semibold">
                            </div>
                            <div>
                                <label class="form-label">Tingkat Kepastian *</label>
                                <select name="primary_certainty" required class="form-input text-xs">
                                    <option value="provisional" {{ ($primaryDiag->certainty ?? '') === 'provisional' ? 'selected' : '' }}>Provisional (Diagnosis Kerja)</option>
                                    <option value="suspected" {{ ($primaryDiag->certainty ?? '') === 'suspected' ? 'selected' : '' }}>Suspected (Dugaan Awal)</option>
                                    <option value="confirmed" {{ ($primaryDiag->certainty ?? '') === 'confirmed' ? 'selected' : '' }}>Confirmed (Definitif)</option>
                                </select>
                            </div>
                        </div>

                        <div class="grid md:grid-cols-3 gap-4">
                            <div>
                                <label class="form-label">Keparahan *</label>
                                <select name="primary_severity" required class="form-input text-xs">
                                    <option value="mild" {{ ($primaryDiag->severity ?? '') === 'mild' ? 'selected' : '' }}>Ringan (Mild)</option>
                                    <option value="moderate" {{ ($primaryDiag->severity ?? 'moderate') === 'moderate' ? 'selected' : '' }}>Sedang (Moderate)</option>
                                    <option value="severe" {{ ($primaryDiag->severity ?? '') === 'severe' ? 'selected' : '' }}>Berat (Severe)</option>
                                </select>
                            </div>
                            <div class="md:col-span-2">
                                <label class="form-label">Penalaran Klinis</label>
                                <input type="text" name="clinical_reasoning" value="{{ old('clinical_reasoning', $primaryDiag->clinical_reasoning ?? '') }}" class="form-input text-xs">
                            </div>
                        </div>
                    </div>

                    <div class="space-y-3">
                        <div class="flex items-center justify-between">
                            <span class="text-xs font-bold uppercase tracking-wider text-slate-700">Diagnosis Sekunder / Banding</span>
                            <button type="button" @click="addSecondaryDiagnosis()" class="text-xs font-bold text-teal-800 hover:underline">+ Tambah Diagnosis Banding</button>
                        </div>

                        <template x-for="(sec, idx) in secondaryDiagnoses" :key="idx">
                            <div class="p-3.5 rounded-xl border border-slate-200 bg-slate-50 flex flex-col md:flex-row gap-3">
                                <input type="text" :name="`secondary_diagnoses[${idx}][name]`" x-model="sec.name" placeholder="Nama diagnosis banding..." class="form-input text-xs flex-1">
                                <select :name="`secondary_diagnoses[${idx}][type]`" class="form-input text-xs md:w-36">
                                    <option value="secondary">Sekunder</option>
                                    <option value="differential">Banding</option>
                                </select>
                                <select :name="`secondary_diagnoses[${idx}][certainty]`" x-model="sec.certainty" class="form-input text-xs md:w-36">
                                    <option value="provisional">Provisional</option>
                                    <option value="suspected">Suspected</option>
                                    <option value="confirmed">Confirmed</option>
                                </select>
                                <button type="button" @click="removeSecondaryDiagnosis(idx)" class="btn-action-danger">Hapus</button>
                            </div>
                        </template>
                    </div>

                    <div class="pt-4 border-t border-slate-100 flex items-center justify-between gap-3">
                        <button type="button" @click="setStep(2)" class="button-secondary min-h-[44px] text-xs">&larr; Kembali ke Step 2</button>
                        <button type="submit" class="button-primary min-h-[44px] text-xs">Simpan &amp; Lanjut ke Step 4 &rarr;</button>
                    </div>
                </form>
            </div>
        </div>

        <!-- STEP 4: PLAN & RESEP ELEKTRONIK -->
        <div x-show="currentStep === 4" x-cloak class="space-y-6">
            <div class="bg-white rounded-2xl border border-slate-200 p-6 md:p-8 space-y-6">
                <div class="border-b border-slate-100 pb-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                    <div>
                        <span class="text-[11px] font-bold uppercase tracking-wider text-teal-800">Peresepan Dokter Hewan</span>
                        <h2 class="font-outfit text-xl font-bold text-slate-900">Peresepan Obat Pasien</h2>
                        <p class="text-xs text-slate-600 mt-0.5">Mendukung Resep Reguler, Resep Racikan Veteriner, dan Resep Manual.</p>
                    </div>
                    @if($canCopyAndRacikan)
                        <button type="button" @click="openCopyModal('all')" class="button-secondary min-h-[40px] text-xs">Salin dari Resep Lain</button>
                    @endif
                </div>

                <!-- 3-Mode Selector -->
                <div class="grid sm:grid-cols-3 gap-3">
                    <label class="p-3.5 rounded-xl border cursor-pointer" :class="rxMode === 'regular' ? 'bg-teal-50 border-teal-700' : 'bg-white border-slate-200'">
                        <div class="flex items-center justify-between mb-1">
                            <span class="font-bold text-xs text-slate-900">1. Resep Reguler</span>
                            <input type="radio" value="regular" x-model="rxMode" class="text-teal-700">
                        </div>
                        <p class="text-[11px] text-slate-600">Ambil obat dari Master Obat Klinik (/vetmu/app/medicines).</p>
                    </label>
                    <label class="p-3.5 rounded-xl border cursor-pointer {{ !$canCopyAndRacikan ? 'opacity-60' : '' }}" :class="rxMode === 'compounded' ? 'bg-teal-50 border-teal-700' : 'bg-white border-slate-200'">
                        <div class="flex items-center justify-between mb-1">
                            <span class="font-bold text-xs text-slate-900">2. Resep Racikan</span>
                            <input type="radio" value="compounded" x-model="rxMode" class="text-teal-700">
                        </div>
                        <p class="text-[11px] text-slate-600">Formula racikan puyer, kapsul, atau suspensi.</p>
                    </label>
                    <label class="p-3.5 rounded-xl border cursor-pointer" :class="rxMode === 'manual' ? 'bg-teal-50 border-teal-700' : 'bg-white border-slate-200'">
                        <div class="flex items-center justify-between mb-1">
                            <span class="font-bold text-xs text-slate-900">3. Manual (Kertas)</span>
                            <input type="radio" value="manual" x-model="rxMode" class="text-teal-700">
                        </div>
                        <p class="text-[11px] text-slate-600">Resep ditulis langsung di kertas blanko klinik.</p>
                    </label>
                </div>

                @if($activeRx && $activeRx->items->isNotEmpty())
                    <div class="rounded-xl border border-teal-200 overflow-hidden">
                        <div class="bg-teal-50 px-4 py-2.5 flex items-center justify-between border-b border-teal-200 text-xs">
                            <span class="font-bold text-teal-950">Daftar Obat (#{{ $activeRx->prescription_number }})</span>
                            <span class="font-bold text-teal-900">{{ $activeRx->items->count() }} Item</span>
                        </div>
                        <div class="divide-y divide-slate-200 bg-white">
                            @foreach($activeRx->items as $item)
                                <div class="p-3.5 flex flex-col md:flex-row md:items-center justify-between gap-3 text-xs">
                                    <div class="space-y-1">
                                        <div class="font-bold text-slate-900 text-sm">
                                            {{ $item->is_racikan ? ('Racikan: ' . ($item->racikan_name ?: $item->medicine_name_snapshot)) : $item->medicine_name_snapshot }}
                                        </div>
                                        @if($item->is_racikan && $item->composition)
                                            <div class="text-slate-700">Komposisi: {{ $item->composition }}</div>
                                        @endif
                                        <div class="text-slate-600">
                                            @if(!$item->is_racikan) Dosis: {{ $item->dose_value }} {{ $item->dose_unit }} &bull; @endif
                                            {{ $item->frequency_value }} &bull; {{ $item->duration_value }} &bull; Qty: {{ (int) round((float) $item->quantity_value) }} {{ $item->quantity_unit }}
                                            @if($item->unit_price_snapshot !== null)
                                                &bull; <strong class="text-teal-800">Rp {{ number_format((float) $item->unit_price_snapshot, 0, ',', '.') }} / {{ $item->quantity_unit }}</strong>
                                            @endif
                                        </div>
                                        <div class="text-slate-600 italic">{{ $item->usage_instructions }}</div>
                                    </div>
                                    <form method="POST" action="{{ route('vetmu.medical-records.prescription.delete', $item) }}">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn-action-danger">Hapus</button>
                                    </form>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endif

                <!-- Form Mode 1: Reguler -->
                <div x-show="rxMode === 'regular'" class="p-5 rounded-2xl bg-slate-50 border border-slate-200 space-y-4">
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                        <div class="text-xs font-bold uppercase tracking-wider text-slate-800">Tambah Obat Reguler dari Master Obat Klinik</div>
                        @if($membership->isOwner())
                            <a href="{{ route('vetmu.medicines.index') }}" class="text-xs font-bold text-teal-800 hover:underline">Kelola Master Obat &rarr;</a>
                        @endif
                    </div>

                    @if($medicinesCatalog->isEmpty())
                        <div class="p-4 rounded-xl bg-amber-50 border border-amber-200 text-xs text-amber-950 space-y-2">
                            <div class="font-bold">Belum ada obat aktif di Master Obat Klinik.</div>
                            @if($membership->isOwner())
                                <p>Silakan input obat beserta harga jual terlebih dahulu di menu Master Obat Klinik sebelum meresepkan.</p>
                                <a href="{{ route('vetmu.medicines.index') }}" class="button-primary min-h-[40px] text-xs inline-flex">Input Obat di /vetmu/app/medicines</a>
                            @else
                                <p>Hubungi Owner Klinik untuk menginput daftar obat di menu Master Obat Klinik terlebih dahulu.</p>
                            @endif
                        </div>
                    @else
                        <form method="POST" action="{{ route('vetmu.medical-records.prescription.add', $record) }}" class="space-y-3">
                            @csrf
                            <input type="hidden" name="is_racikan" value="0">
                            <input type="hidden" id="rx_medicine_id" name="medicine_id">
                            <input type="hidden" id="rx_active_ingredient" name="active_ingredient">
                            <input type="hidden" id="rx_concentration_value" name="concentration_value">
                            <input type="hidden" id="rx_concentration_unit" name="concentration_unit">

                            <div class="p-3.5 rounded-xl bg-white border border-teal-200 space-y-3">
                                <div class="grid md:grid-cols-3 gap-3">
                                    <div>
                                        <label for="rx_medicine_filter" class="form-label">Filter Daftar Obat</label>
                                        <input id="rx_medicine_filter" type="text" x-model="rxMedicineSearch" placeholder="Ketik nama obat / zat aktif..." class="form-input text-xs bg-white">
                                    </div>
                                    <div class="md:col-span-2">
                                        <label for="rx_vet_medicine_id" class="form-label">Pilih Obat dari Master Obat Klinik *</label>
                                        <select id="rx_vet_medicine_id" name="vet_medicine_id" required
                                            x-model="selectedRxMedId"
                                            @change="selectMedicineById($event.target.value)"
                                            class="form-input text-xs bg-white font-semibold">
                                            <option value="">-- Pilih Obat Klinik ({{ $medicinesCatalog->count() }} tersedia) --</option>
                                            <template x-for="med in filteredClinicMedicines" :key="med.vet_medicine_id">
                                                <option :value="String(med.vet_medicine_id)" x-text="med.label"></option>
                                            </template>
                                        </select>
                                    </div>
                                </div>

                                <div x-show="selectedRxMed" x-cloak class="flex flex-wrap items-center justify-between gap-2 px-3 py-2 rounded-lg bg-teal-50 border border-teal-200 text-xs text-teal-950">
                                    <div>
                                        <strong x-text="selectedRxMed?.name"></strong>
                                        <span class="text-teal-800" x-show="selectedRxMed?.active_ingredient" x-text="'(' + selectedRxMed?.active_ingredient + ')'"></span>
                                    </div>
                                    <div class="flex items-center gap-3 font-semibold">
                                        <span>Harga: <strong x-text="formatRupiah(selectedRxMed?.sell_price) + ' / ' + (selectedRxMed?.unit || '')"></strong></span>
                                        <span x-show="selectedRxMed?.track_stock"
                                            :class="(selectedRxMed?.stock_qty ?? 0) <= 0 ? 'text-rose-700' : 'text-teal-800'"
                                            x-text="'Stok: ' + (selectedRxMed?.stock_qty ?? 0)"></span>
                                    </div>
                                </div>
                            </div>

                            <div class="grid md:grid-cols-3 gap-3">
                                <div class="md:col-span-2">
                                    <label class="form-label">Nama Obat (Sesuai Master Obat) *</label>
                                    <input type="text" id="rx_medicine_name" name="medicine_name" required readonly placeholder="Otomatis terisi saat memilih obat di atas" class="form-input text-xs bg-slate-100 text-slate-800">
                                </div>
                                <div>
                                    <label class="form-label">Bentuk Sediaan *</label>
                                    <select id="rx_dosage_form" name="dosage_form" required class="form-input text-xs bg-white">
                                        @foreach(['tablet', 'kapsul', 'sirup', 'injeksi', 'salep', 'tetes', 'spot-on', 'puyer'] as $df)
                                            <option value="{{ $df }}">{{ ucfirst($df) }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>

                            <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
                                <div>
                                    <label class="form-label">Dosis *</label>
                                    <input type="number" step="0.01" name="dose_value" value="1" required class="form-input text-xs bg-white">
                                </div>
                                <div>
                                    <label class="form-label">Satuan Dosis *</label>
                                    <input type="text" id="rx_dose_unit" name="dose_unit" value="tablet" required class="form-input text-xs bg-white">
                                </div>
                                <div>
                                    <label class="form-label">Basis Dosis *</label>
                                    <select name="dose_basis" required class="form-input text-xs bg-white">
                                        <option value="fixed">Tetap</option>
                                        <option value="per_kg">Per kg BB</option>
                                        <option value="other">Lainnya</option>
                                    </select>
                                </div>
                                <div>
                                    <label class="form-label">Rute *</label>
                                    <select name="administration_route" required class="form-input text-xs bg-white">
                                        <option value="oral">Oral</option>
                                        <option value="topikal">Topikal</option>
                                        <option value="subkutan">Subkutan</option>
                                        <option value="intramuskular">Intramuskular</option>
                                        <option value="tetes_mata">Tetes Mata</option>
                                        <option value="tetes_telinga">Tetes Telinga</option>
                                    </select>
                                </div>
                            </div>

                            <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
                                <div>
                                    <label class="form-label">Frekuensi *</label>
                                    <input type="text" name="frequency_value" value="2x sehari" required class="form-input text-xs bg-white">
                                </div>
                                <div>
                                    <label class="form-label">Durasi *</label>
                                    <input type="text" name="duration_value" value="5 hari" required class="form-input text-xs bg-white">
                                </div>
                                <div>
                                    <label class="form-label">Jumlah (Qty)</label>
                                    <input type="number" step="1" min="1" name="quantity_value" value="1" class="form-input text-xs bg-white">
                                </div>
                                <div>
                                    <label class="form-label">Satuan Jumlah</label>
                                    <input type="text" id="rx_quantity_unit" name="quantity_unit" value="tablet" class="form-input text-xs bg-white">
                                </div>
                            </div>

                            <div class="grid md:grid-cols-2 gap-3">
                                <div>
                                    <label class="form-label">Aturan Pakai *</label>
                                    <input type="text" name="usage_instructions" value="Diberikan sesudah makan" required class="form-input text-xs bg-white">
                                </div>
                                <div>
                                    <label class="form-label">Peringatan</label>
                                    <input type="text" name="warnings" class="form-input text-xs bg-white">
                                </div>
                            </div>

                            <button type="submit" class="button-primary min-h-[44px] text-xs">+ Masukkan Obat ke Resep</button>
                        </form>
                    @endif
                </div>

                <!-- Form Mode 2: Racikan -->
                <div x-show="rxMode === 'compounded'" x-cloak class="p-5 rounded-2xl bg-slate-50 border border-slate-200 space-y-4">
                    @if(!$canCopyAndRacikan)
                        <div class="p-4 rounded-xl bg-amber-50 border border-amber-200 text-xs text-amber-950">
                            Resep Racikan hanya tersedia pada paket langganan yang mengaktifkan fitur Copy Resep &amp; Racikan.
                        </div>
                    @else
                        <div class="text-xs font-bold uppercase tracking-wider text-slate-800">Tambah Sediaan Racikan Veteriner</div>
                        <form method="POST" action="{{ route('vetmu.medical-records.prescription.add', $record) }}" class="space-y-3">
                            @csrf
                            <input type="hidden" name="is_racikan" value="1">
                            @if($medicinesCatalog->isNotEmpty())
                                <div class="p-3 rounded-xl bg-white border border-teal-200 space-y-2">
                                    <label for="rx_racikan_vet_medicine_id" class="form-label">Ambil Obat Dasar dari Master Obat Klinik (Untuk Tarif &amp; Jasa Racik)</label>
                                    <div class="flex flex-col sm:flex-row gap-2">
                                        <select id="rx_racikan_vet_medicine_id" name="vet_medicine_id" x-model="racikanBaseMedId" class="form-input text-xs bg-white flex-1">
                                            <option value="">-- Opsional: Pilih obat dasar dari /vetmu/app/medicines --</option>
                                            <template x-for="med in medicinesList" :key="med.vet_medicine_id">
                                                <option :value="String(med.vet_medicine_id)" x-text="med.label"></option>
                                            </template>
                                        </select>
                                        <button type="button" @click="appendClinicMedToComposition()" class="button-secondary min-h-[40px] text-xs shrink-0">+ Sisipkan ke Komposisi</button>
                                    </div>
                                </div>
                            @endif
                            <div class="grid md:grid-cols-3 gap-3">
                                <div class="md:col-span-2">
                                    <label class="form-label">Nama Racikan *</label>
                                    <input type="text" name="racikan_name" required class="form-input text-xs bg-white">
                                </div>
                                <div>
                                    <label class="form-label">Bentuk Sediaan *</label>
                                    <select name="dosage_form" required class="form-input text-xs bg-white">
                                        <option value="puyer">Puyer / Pulveres</option>
                                        <option value="kapsul">Kapsul Racikan</option>
                                        <option value="sirup">Sirup Racik</option>
                                        <option value="salep">Salep Racik</option>
                                    </select>
                                </div>
                            </div>
                            <div>
                                <label class="form-label">Komposisi / Formula *</label>
                                <textarea id="rx_racikan_composition" name="composition" rows="2" required class="form-input text-xs font-mono bg-white"></textarea>
                            </div>
                            <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
                                <div>
                                    <label class="form-label">Qty *</label>
                                    <input type="number" step="1" min="1" name="quantity_value" value="10" required class="form-input text-xs bg-white">
                                </div>
                                <div>
                                    <label class="form-label">Satuan *</label>
                                    <input type="text" name="quantity_unit" value="bungkus" required class="form-input text-xs bg-white">
                                </div>
                                <div>
                                    <label class="form-label">Rute *</label>
                                    <select name="administration_route" required class="form-input text-xs bg-white">
                                        <option value="oral">Oral</option>
                                        <option value="topikal">Topikal</option>
                                    </select>
                                </div>
                                <div>
                                    <label class="form-label">Frekuensi *</label>
                                    <input type="text" name="frequency_value" value="2x sehari" required class="form-input text-xs bg-white">
                                </div>
                            </div>
                            <div class="grid md:grid-cols-3 gap-3">
                                <div>
                                    <label class="form-label">Durasi *</label>
                                    <input type="text" name="duration_value" value="5 hari" required class="form-input text-xs bg-white">
                                </div>
                                <div class="md:col-span-2">
                                    <label class="form-label">Aturan Pakai *</label>
                                    <input type="text" name="usage_instructions" value="Campur 1 bungkus ke sedikit makanan, berikan sesudah makan" required class="form-input text-xs bg-white">
                                </div>
                            </div>
                            <button type="submit" class="button-primary min-h-[42px] text-xs">+ Masukkan Racikan ke Resep</button>
                        </form>
                    @endif
                </div>

                <!-- Form Mode 3: Manual -->
                <div x-show="rxMode === 'manual'" x-cloak class="p-5 rounded-2xl bg-amber-50 border border-amber-200 space-y-3">
                    <div class="text-xs font-bold uppercase tracking-wider text-amber-950">Mode Resep Manual (Kertas Fisik)</div>
                    <form method="POST" action="{{ route('vetmu.medical-records.prescription.mode', $record) }}" class="space-y-3">
                        @csrf
                        <input type="hidden" name="prescription_type" value="manual">
                        <textarea name="notes" rows="2" class="form-input text-xs bg-white" placeholder="Catatan resep fisik (opsional)...">{{ old('notes', $activeRx && $activeRx->isManual() ? $activeRx->notes : '') }}</textarea>
                        <button type="submit" class="button-primary min-h-[40px] text-xs">Konfirmasi Mode Resep Manual</button>
                    </form>
                </div>
            </div>

            <!-- Form Plan, Tindakan Layanan Klinik & Home Care -->
            <div class="bg-white rounded-2xl border border-slate-200 p-6 md:p-8 space-y-6">
                <div class="border-b border-slate-100 pb-4">
                    <span class="text-[11px] font-bold uppercase tracking-wider text-teal-800">Langkah 4 dari 5</span>
                    <h2 class="font-outfit text-xl font-bold text-slate-900">Plan, Tindakan Klinik &amp; Instruksi Rumah</h2>
                </div>

                <form method="POST" action="{{ route('vetmu.medical-records.save-step', ['record' => $record->id, 'step' => 'plan']) }}" class="space-y-6">
                    @csrf
                    <input type="hidden" name="service_ids_submitted" value="1">

                    @if($clinicServices->isNotEmpty())
                        <div class="p-4 rounded-xl bg-teal-50/50 border border-teal-200 space-y-3">
                            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                                <div class="text-xs font-bold uppercase tracking-wider text-teal-900">Pilih Layanan / Tindakan Klinik (Otomatis Masuk Draf Tagihan Owner)</div>
                                <span x-show="serviceSyncStatus" x-cloak class="text-[11px] font-bold text-teal-800" x-text="serviceSyncStatus"></span>
                            </div>
                            <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-2.5 text-xs">
                                @foreach($clinicServices as $svc)
                                    <label class="flex items-start gap-2.5 p-3 rounded-xl border-2 cursor-pointer transition min-h-[44px]"
                                        :class="selectedServices.includes('{{ $svc->id }}')
                                            ? 'bg-teal-800 border-teal-900 text-white shadow-xs'
                                            : 'bg-white border-slate-200 text-slate-900 hover:border-teal-400'">
                                        <input type="checkbox" name="service_ids[]" value="{{ $svc->id }}"
                                            x-model="selectedServices"
                                            @change="syncSelectedServices()"
                                            class="mt-0.5 rounded text-teal-700">
                                        <div>
                                            <div class="font-bold" :class="selectedServices.includes('{{ $svc->id }}') ? 'text-white' : 'text-slate-900'">{{ $svc->name }}</div>
                                            <div class="text-[11px]" :class="selectedServices.includes('{{ $svc->id }}') ? 'text-teal-100' : 'text-slate-600'">{{ $svc->category_label }} &bull; Rp {{ number_format((float) $svc->price, 0, ',', '.') }}</div>
                                        </div>
                                    </label>
                                @endforeach
                            </div>
                        </div>
                    @endif

                    <div>
                        <label class="form-label">Catatan Tindakan Medis / Terapi di Klinik</label>
                        <textarea name="treatment_notes" rows="3" class="form-input text-sm">{{ old('treatment_notes', $record->treatment_notes) }}</textarea>
                    </div>

                    <div>
                        <label class="form-label">Instruksi Perawatan di Rumah (Home Care) *</label>
                        <textarea name="home_care_instruction" rows="3" required class="form-input text-sm">{{ old('home_care_instruction', $advices['home_care']->instruction ?? $record->recommendation) }}</textarea>
                    </div>

                    <div>
                        <label class="form-label text-rose-800">Tanda Bahaya (Red Flags) *</label>
                        <textarea name="warning_signs" rows="2" required class="form-input text-sm">{{ old('warning_signs', $advices['warning_sign']->instruction ?? 'Jika hewan mengalami sesak napas, lemas total, atau muntah terus menerus, segera bawa kembali ke klinik.') }}</textarea>
                    </div>

                    <div class="p-4 rounded-xl bg-slate-50 border border-slate-200 grid md:grid-cols-2 gap-4">
                        <div>
                            <label class="form-label">Tanggal Kontrol Ulang (Opsional)</label>
                            <input type="date" name="followup_date" min="{{ date('Y-m-d') }}" value="{{ old('followup_date', $followup && $followup->scheduled_at ? $followup->scheduled_at->format('Y-m-d') : '') }}" class="form-input text-xs">
                        </div>
                        <div>
                            <label class="form-label">Catatan Kontrol</label>
                            <input type="text" name="followup_reason" value="{{ old('followup_reason', $followup->reason ?? 'Evaluasi respons pengobatan') }}" class="form-input text-xs">
                        </div>
                    </div>

                    <div>
                        <label class="form-label">Catatan Internal Dokter (Tidak Ditampilkan ke Pemilik)</label>
                        <textarea name="internal_notes" rows="2" class="form-input text-xs bg-slate-50">{{ old('internal_notes', $record->internal_notes) }}</textarea>
                    </div>

                    <div class="pt-4 border-t border-slate-100 flex items-center justify-between gap-3">
                        <button type="button" @click="setStep(3)" class="button-secondary min-h-[44px] text-xs">&larr; Kembali ke Step 3</button>
                        <button type="submit" class="button-primary min-h-[44px] text-xs">Simpan &amp; Lanjut ke Step 5 &rarr;</button>
                    </div>
                </form>
            </div>
        </div>

        <!-- STEP 5: REVIEW & FINALISASI -->
        <div x-show="currentStep === 5" x-cloak>
            <div class="bg-white rounded-2xl border border-slate-200 p-6 md:p-8 space-y-6">
                <div class="border-b border-slate-100 pb-4">
                    <span class="text-[11px] font-bold uppercase tracking-wider text-teal-800">Langkah 5 dari 5</span>
                    <h2 class="font-outfit text-xl font-bold text-slate-900">Review Akhir &amp; Finalisasi Rekam Medis</h2>
                </div>

                <div class="grid md:grid-cols-2 gap-4 text-xs">
                    <div class="p-4 rounded-xl border border-slate-200 bg-slate-50 space-y-1.5">
                        <div class="flex justify-between font-bold text-slate-900">
                            <span>1. Subjective</span>
                            <button type="button" @click="setStep(1)" class="text-teal-800 hover:underline">Edit</button>
                        </div>
                        <div><strong>Keluhan:</strong> {{ $subj->member_complaint ?? $record->chief_complaint }}</div>
                        <div><strong>Onset:</strong> {{ $subj->symptom_onset ?? '-' }}</div>
                    </div>
                    <div class="p-4 rounded-xl border border-slate-200 bg-slate-50 space-y-1.5">
                        <div class="flex justify-between font-bold text-slate-900">
                            <span>2. Objective</span>
                            <button type="button" @click="setStep(2)" class="text-teal-800 hover:underline">Edit</button>
                        </div>
                        <div><strong>Berat:</strong> {{ $record->weight }} kg &bull; <strong>Suhu:</strong> {{ $record->temperature }} °C</div>
                        <div><strong>Kondisi:</strong> {{ $record->general_condition }}</div>
                    </div>
                    <div class="p-4 rounded-xl border border-slate-200 bg-slate-50 space-y-1.5">
                        <div class="flex justify-between font-bold text-slate-900">
                            <span>3. Assessment</span>
                            <button type="button" @click="setStep(3)" class="text-teal-800 hover:underline">Edit</button>
                        </div>
                        @if($primaryDiag)
                            <div class="font-bold text-slate-900">{{ $primaryDiag->diagnosis_name }}</div>
                            <div>{{ ucfirst($primaryDiag->certainty) }} &bull; {{ ucfirst($primaryDiag->severity) }}</div>
                        @else
                            <div class="text-rose-700 font-bold">Belum ada diagnosis utama.</div>
                        @endif
                    </div>
                    <div class="p-4 rounded-xl border border-slate-200 bg-slate-50 space-y-1.5">
                        <div class="flex justify-between font-bold text-slate-900">
                            <span>4. Plan &amp; Resep</span>
                            <button type="button" @click="setStep(4)" class="text-teal-800 hover:underline">Edit</button>
                        </div>
                        <div><strong>Resep:</strong> {{ $activeRx ? $activeRx->type_label . ' (' . $activeRx->items->count() . ' item)' : 'Tidak ada' }}</div>
                        <div><strong>Tindakan Klinik Terpilih:</strong> <span x-text="selectedServices.length"></span> layanan</div>
                    </div>
                </div>

                <form method="POST" action="{{ route('vetmu.medical-records.finalize', $record) }}" class="p-5 rounded-2xl bg-teal-50 border border-teal-200 space-y-4">
                    @csrf
                    <p class="text-xs text-slate-800">
                        Setelah difinalisasi, tagihan otomatis masuk ke Kasir Owner. Pemilik pasien menyelesaikan pembayaran di Kasir terlebih dahulu sebelum mengambil obat di Farmasi.
                    </p>
                    <label class="flex items-center gap-2 text-xs font-semibold text-slate-900 cursor-pointer">
                        <input type="checkbox" required class="rounded text-teal-700">
                        <span>Saya mengonfirmasi hasil pemeriksaan, diagnosis, dan resep telah diverifikasi secara klinis.</span>
                    </label>
                    <div class="flex items-center justify-between gap-3 pt-2 border-t border-teal-200">
                        <button type="button" @click="setStep(4)" class="button-secondary min-h-[44px] text-xs">&larr; Kembali ke Step 4</button>
                        <button type="submit" class="button-primary min-h-[44px] text-xs">Finalisasi &amp; Terbitkan Rekam Medis</button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Modal Riwayat Pasien -->
        <div x-show="showHistoryModal" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/60" role="dialog" aria-modal="true">
            <div class="bg-white rounded-2xl max-w-2xl w-full max-h-[80vh] flex flex-col overflow-hidden border border-slate-200">
                <div class="p-5 border-b border-slate-200 flex items-center justify-between">
                    <h3 class="font-outfit font-bold text-lg text-slate-900">Riwayat Pasien: {{ $record->patient_name }}</h3>
                    <button type="button" @click="showHistoryModal = false" class="min-h-[40px] min-w-[40px] rounded-lg hover:bg-slate-100 font-bold text-slate-700">Tutup</button>
                </div>
                <div class="p-5 overflow-y-auto space-y-3 text-xs">
                    @forelse($previousRecords as $prev)
                        <div class="p-3.5 rounded-xl border border-slate-200 bg-slate-50 space-y-1">
                            <div class="flex justify-between font-mono font-bold text-slate-900">
                                <span>{{ $prev->record_number }}</span>
                                <span>{{ $prev->completed_at?->format('d M Y') }}</span>
                            </div>
                            <div>Diagnosis: <strong>{{ $prev->primaryDiagnosis?->diagnosis_name ?? '-' }}</strong></div>
                            <div>Dokter: {{ $prev->doctor?->name ?? '-' }} &bull; BB: {{ $prev->weight }} kg</div>
                            <a href="{{ route('vetmu.medical-records.show', $prev) }}" class="text-teal-800 font-bold hover:underline inline-block mt-1">Buka Detail &rarr;</a>
                        </div>
                    @empty
                        <div class="py-8 text-center text-slate-600">Belum ada riwayat pemeriksaan terdahulu di klinik ini.</div>
                    @endforelse
                </div>
            </div>
        </div>

        <!-- Modal Salin Resep (Scoped ke Klinik) -->
        @if($canCopyAndRacikan)
            <div x-show="showCopyModal" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/60" role="dialog" aria-modal="true">
                <div class="bg-white rounded-2xl max-w-3xl w-full max-h-[85vh] flex flex-col overflow-hidden border border-slate-200">
                    <div class="p-5 bg-teal-900 text-white flex items-center justify-between">
                        <div>
                            <h3 class="font-outfit font-bold text-base">Salin Resep Pasien Klinik</h3>
                            <p class="text-xs text-teal-100">Hanya menampilkan arsip resep dari {{ $clinic->name }}</p>
                        </div>
                        <button type="button" @click="showCopyModal = false" class="px-3 py-1.5 rounded-lg bg-white/15 hover:bg-white/25 text-xs font-bold">Tutup</button>
                    </div>
                    <div class="p-4 border-b border-slate-200 bg-slate-50">
                        <input type="text" x-model="copySearch" placeholder="Cari nama pasien, pemilik, nomor resep, atau obat..." class="form-input text-xs bg-white">
                    </div>
                    <div class="p-4 overflow-y-auto space-y-3 text-xs">
                        <template x-if="filteredCopyablePrescriptions.length === 0">
                            <div class="py-8 text-center text-slate-600">Tidak ada resep yang cocok untuk disalin.</div>
                        </template>
                        <template x-for="rx in filteredCopyablePrescriptions" :key="rx.id">
                            <div class="p-4 rounded-xl border border-slate-200 space-y-2">
                                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                                    <div>
                                        <span class="font-bold text-slate-900" x-text="rx.patient_name"></span>
                                        <span class="text-slate-600" x-text="'(' + rx.species_label + ')'"></span>
                                        <span class="font-mono text-slate-600 ml-1" x-text="rx.prescription_number"></span>
                                    </div>
                                    <form method="POST" action="{{ route('vetmu.medical-records.prescription.copy', $record) }}">
                                        @csrf
                                        <input type="hidden" name="prescription_id" :value="rx.id">
                                        <button type="submit" class="btn-action-primary">Salin Semua Item</button>
                                    </form>
                                </div>
                                <div class="text-slate-600">Diagnosis: <strong x-text="rx.diagnosis_name"></strong></div>
                                <div class="space-y-1 pt-1">
                                    <template x-for="it in rx.items" :key="it.id">
                                        <div class="flex items-center justify-between gap-2 bg-slate-50 p-2 rounded-lg">
                                            <div>
                                                <strong x-text="it.name"></strong>
                                                <div class="text-[11px] text-slate-600" x-text="it.summary"></div>
                                            </div>
                                            <form method="POST" action="{{ route('vetmu.medical-records.prescription.copy', $record) }}">
                                                @csrf
                                                <input type="hidden" name="prescription_item_id" :value="it.id">
                                                <button type="submit" class="btn-action-secondary">Salin Item</button>
                                            </form>
                                        </div>
                                    </template>
                                </div>
                            </div>
                        </template>
                    </div>
                </div>
            </div>
        @endif
    </div>
</x-vetmu-layout>
