<x-vetmu-layout>
    <div class="py-6 sm:py-8 max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
        <div>
            <a href="{{ route('vetmu.medical-records.index') }}" class="text-xs font-bold text-teal-800 hover:underline">&larr; Kembali ke Rekam Medis</a>
            <h1 class="font-outfit text-2xl font-bold text-slate-900 mt-1">Mulai Pemeriksaan SOAP Baru</h1>
            <p class="text-xs sm:text-sm text-slate-600 mt-1">
                Pilih pasien terdaftar di {{ $clinic->name }} atau daftarkan cepat pasien walk-in baru di tempat.
                @if($remainingQuota !== null)
                    &bull; Sisa kuota rekam medis bulan ini: <strong>{{ $remainingQuota }}</strong>
                @endif
            </p>
        </div>

        @if($errors->any())
            <div class="p-4 rounded-xl bg-rose-50 border border-rose-200 text-xs text-rose-900 space-y-1">
                @foreach($errors->all() as $err)
                    <div>{{ $err }}</div>
                @endforeach
            </div>
        @endif

        <form method="POST" action="{{ route('vetmu.medical-records.store') }}" class="bg-white rounded-2xl border border-slate-200 p-6 space-y-6"
            x-data="{
                patientMode: '{{ old('patient_mode', ($selectedPatient || $patients->isNotEmpty()) ? 'existing' : 'quick_new') }}',
                search: '',
                selectedId: '{{ old('vet_patient_id', $selectedPatient?->id ?? '') }}',
                patients: {{ json_encode($patientsData, JSON_HEX_APOS | JSON_HEX_AMP) }},
                get selectedPatient() {
                    return this.patients.find(p => String(p.id) === String(this.selectedId)) || null;
                },
                get filteredPatients() {
                    const q = (this.search || '').trim().toLowerCase();
                    if (!q) return this.patients.slice(0, 12);
                    return this.patients.filter(p => p.search_text.includes(q)).slice(0, 20);
                }
            }">
            @csrf

            <div class="flex flex-wrap gap-3 p-3 rounded-xl bg-slate-50 border border-slate-200 text-xs">
                <label class="flex items-center gap-2 cursor-pointer font-bold">
                    <input type="radio" name="patient_mode" value="existing" x-model="patientMode" class="text-teal-700">
                    <span>Pilih Pasien Klinik Terdaftar ({{ $patients->count() }})</span>
                </label>
                <label class="flex items-center gap-2 cursor-pointer font-bold">
                    <input type="radio" name="patient_mode" value="quick_new" x-model="patientMode" class="text-teal-700">
                    <span>+ Daftar Cepat Pasien Walk-In Baru</span>
                </label>
            </div>

            <!-- Mode Existing Patient -->
            <div x-show="patientMode === 'existing'" class="space-y-3">
                <input type="hidden" name="vet_patient_id" :value="selectedId">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                    <label for="patient-search-input" class="form-label mb-0">Cari Pasien Klinik *</label>
                    <button type="button" x-show="selectedPatient" x-cloak @click="selectedId = ''"
                        title="Klik untuk membatalkan pilihan pasien"
                        class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-teal-800 hover:bg-teal-900 text-white text-[11px] font-bold transition cursor-pointer">
                        <span>Dipilih:</span>
                        <span x-text="selectedPatient?.name"></span>
                        (<span class="font-mono" x-text="selectedPatient?.patient_code"></span>)
                        <span class="ml-1 text-teal-200">&times;</span>
                    </button>
                </div>
                <input id="patient-search-input" type="text" x-model="search" placeholder="Ketik nama hewan, kode pasien, spesies, atau nama pemilik..." class="form-input text-sm">

                <div class="grid sm:grid-cols-2 gap-3 max-h-72 overflow-y-auto p-1" role="group" aria-label="Daftar pasien klinik (klik untuk memilih, klik lagi untuk batal)">
                    <template x-for="p in filteredPatients" :key="p.id">
                        <label
                            class="relative block cursor-pointer rounded-xl border-2 p-3.5 text-left transition min-h-[44px] focus-within:ring-4 focus-within:ring-teal-200"
                            :class="String(selectedId) === String(p.id)
                                ? 'border-teal-900 bg-teal-800 text-white shadow-md ring-2 ring-teal-700/30'
                                : 'border-slate-200 bg-white text-slate-900 hover:border-teal-400 hover:bg-slate-50'">
                            <input type="checkbox" class="sr-only" :value="String(p.id)"
                                :checked="String(selectedId) === String(p.id)"
                                @change="selectedId = $event.target.checked ? String(p.id) : ''">
                            <div class="flex items-start justify-between gap-2">
                                <div class="flex items-center gap-2 min-w-0">
                                    <span class="font-bold text-sm truncate"
                                        :class="String(selectedId) === String(p.id) ? 'text-white' : 'text-slate-900'"
                                        x-text="p.name"></span>
                                    <span x-show="String(selectedId) === String(p.id)" x-cloak
                                        class="inline-flex items-center gap-1 rounded-full bg-white px-2 py-0.5 text-[10px] font-extrabold text-teal-900 shrink-0">
                                        <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M5 13l4 4L19 7" />
                                        </svg>
                                        Terpilih
                                    </span>
                                </div>
                                <span class="text-[11px] font-mono shrink-0"
                                    :class="String(selectedId) === String(p.id) ? 'text-teal-100' : 'text-slate-600'"
                                    x-text="p.patient_code"></span>
                            </div>
                            <div class="text-xs mt-1"
                                :class="String(selectedId) === String(p.id) ? 'text-teal-50' : 'text-slate-700'">
                                <span x-text="p.species_label"></span> &bull; <span x-text="p.breed"></span> &bull; <span x-text="p.gender_label"></span>
                            </div>
                            <div class="text-[11px] mt-1"
                                :class="String(selectedId) === String(p.id) ? 'text-teal-100' : 'text-slate-600'">
                                Pemilik: <strong x-text="p.owner_name"></strong> (<span x-text="p.owner_phone"></span>)
                            </div>
                        </label>
                    </template>
                </div>
                <div x-show="filteredPatients.length === 0" class="p-4 rounded-xl bg-slate-50 text-xs text-slate-600 text-center">
                    Tidak ada pasien cocok. Pilih opsi "+ Daftar Cepat Pasien Walk-In Baru" di atas.
                </div>
            </div>

            <!-- Mode Quick New Walk-in -->
            <div x-show="patientMode === 'quick_new'" x-cloak class="p-4 rounded-xl bg-slate-50 border border-slate-200 space-y-4">
                <div class="text-xs font-bold uppercase tracking-wider text-slate-700">Registrasi Cepat Walk-In</div>
                <div class="grid sm:grid-cols-2 gap-4">
                    <div>
                        <label class="form-label">Nama Pemilik *</label>
                        <input type="text" name="client_name" value="{{ old('client_name') }}" :required="patientMode === 'quick_new'" class="form-input text-sm">
                    </div>
                    <div>
                        <label class="form-label">No. HP Pemilik</label>
                        <input type="text" name="client_phone" value="{{ old('client_phone') }}" class="form-input text-sm">
                    </div>
                </div>
                <div class="grid sm:grid-cols-4 gap-3">
                    <div>
                        <label class="form-label">Nama Hewan *</label>
                        <input type="text" name="patient_name" value="{{ old('patient_name') }}" :required="patientMode === 'quick_new'" class="form-input text-sm">
                    </div>
                    <div>
                        <label class="form-label">Spesies *</label>
                        <select name="species" class="form-input text-sm">
                            @foreach($speciesOptions as $sKey => $sLabel)
                                <option value="{{ $sKey }}">{{ $sLabel }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="form-label">Kelamin *</label>
                        <select name="gender" class="form-input text-sm">
                            <option value="male">Jantan</option>
                            <option value="female">Betina</option>
                            <option value="unknown" selected>Tidak Diketahui</option>
                        </select>
                    </div>
                    <div>
                        <label class="form-label">Ras / Umur</label>
                        <input type="text" name="breed" value="{{ old('breed') }}" placeholder="Persia / 1 thn" class="form-input text-sm">
                    </div>
                </div>
            </div>

            <div class="grid sm:grid-cols-3 gap-4">
                <div>
                    <label for="service_type" class="form-label">Jenis Kunjungan *</label>
                    <select id="service_type" name="service_type" required class="form-input text-sm">
                        <option value="clinic" {{ old('service_type', 'clinic') === 'clinic' ? 'selected' : '' }}>Pemeriksaan Klinik</option>
                        <option value="online" {{ old('service_type') === 'online' ? 'selected' : '' }}>Telekonsultasi Online</option>
                    </select>
                </div>
                <div class="sm:col-span-2">
                    <label for="symptom_onset" class="form-label">Onset Gejala (Kapan Mulai Tampak)</label>
                    <input id="symptom_onset" type="text" name="symptom_onset" value="{{ old('symptom_onset', 'Baru-baru ini') }}" class="form-input text-sm">
                </div>
            </div>

            <div>
                <label for="chief_complaint" class="form-label">Keluhan Utama Pemilik (Chief Complaint) *</label>
                <textarea id="chief_complaint" name="chief_complaint" rows="3" required class="form-input text-sm" placeholder="Contoh: Tidak mau makan sejak kemarin, bersin dan lemas...">{{ old('chief_complaint') }}</textarea>
            </div>

            <div class="flex justify-end gap-3">
                <a href="{{ route('vetmu.medical-records.index') }}" class="button-secondary min-h-[44px] text-xs">Batal</a>
                <button type="submit" class="button-primary min-h-[44px] text-sm">Mulai Pemeriksaan SOAP &rarr;</button>
            </div>
        </form>
    </div>
</x-vetmu-layout>
