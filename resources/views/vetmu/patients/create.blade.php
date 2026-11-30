<x-vetmu-layout>
    <div class="py-6 sm:py-8 max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
        <div class="flex items-center justify-between gap-4">
            <div>
                <a href="{{ route('vetmu.patients.index') }}" class="text-xs font-bold text-teal-800 hover:underline">&larr; Kembali ke Daftar Pasien</a>
                <h1 class="font-outfit text-2xl font-bold text-slate-900 mt-1">Pendaftaran Pasien Walk-In Baru</h1>
            </div>
        </div>

        @if($errors->any())
            <div class="p-4 rounded-xl bg-rose-50 border border-rose-200 text-xs text-rose-900 space-y-1">
                @foreach($errors->all() as $err)
                    <div>{{ $err }}</div>
                @endforeach
            </div>
        @endif

        <form method="POST" action="{{ route('vetmu.patients.store') }}" class="bg-white rounded-2xl border border-slate-200 p-6 space-y-6" x-data="{ clientMode: '{{ old('client_mode', 'new') }}' }">
            @csrf

            <!-- Data Pemilik -->
            <div class="p-4 rounded-xl bg-slate-50 border border-slate-200 space-y-4">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                    <div class="text-xs font-bold uppercase tracking-wider text-slate-700">1. Data Pemilik Hewan</div>
                    @if($clients->isNotEmpty())
                        <div class="flex gap-3 text-xs">
                            <label class="flex items-center gap-1.5 cursor-pointer font-semibold">
                                <input type="radio" name="client_mode" value="new" x-model="clientMode" class="text-teal-700">
                                <span>Pemilik Baru</span>
                            </label>
                            <label class="flex items-center gap-1.5 cursor-pointer font-semibold">
                                <input type="radio" name="client_mode" value="existing" x-model="clientMode" class="text-teal-700">
                                <span>Pemilik Sudah Terdaftar</span>
                            </label>
                        </div>
                    @else
                        <input type="hidden" name="client_mode" value="new">
                    @endif
                </div>

                @if($clients->isNotEmpty())
                    <div x-show="clientMode === 'existing'" x-cloak>
                        <label class="form-label">Pilih Pemilik Terdaftar *</label>
                        <select name="vet_client_id" class="form-input text-sm">
                            <option value="">-- Pilih Pemilik --</option>
                            @foreach($clients as $cl)
                                <option value="{{ $cl->id }}" {{ old('vet_client_id') == $cl->id ? 'selected' : '' }}>
                                    {{ $cl->name }} ({{ $cl->client_code }}) @if($cl->phone) - {{ $cl->phone }} @endif
                                </option>
                            @endforeach
                        </select>
                    </div>
                @endif

                <div x-show="clientMode === 'new'" class="grid sm:grid-cols-2 gap-4">
                    <div>
                        <label class="form-label">Nama Pemilik *</label>
                        <input type="text" name="client_name" value="{{ old('client_name') }}" :required="clientMode === 'new'" class="form-input text-sm">
                    </div>
                    <div>
                        <label class="form-label">No. HP / WhatsApp</label>
                        <input type="text" name="client_phone" value="{{ old('client_phone') }}" class="form-input text-sm">
                    </div>
                    <div>
                        <label class="form-label">Email (Opsional)</label>
                        <input type="email" name="client_email" value="{{ old('client_email') }}" class="form-input text-sm">
                    </div>
                    <div>
                        <label class="form-label">Alamat (Opsional)</label>
                        <input type="text" name="client_address" value="{{ old('client_address') }}" class="form-input text-sm">
                    </div>
                </div>
            </div>

            <!-- Data Hewan Pasien -->
            <div class="p-4 rounded-xl bg-slate-50 border border-slate-200 space-y-4">
                <div class="text-xs font-bold uppercase tracking-wider text-slate-700">2. Data Hewan Pasien (Multi-Spesies)</div>
                <div class="grid sm:grid-cols-3 gap-4">
                    <div>
                        <label class="form-label">Nama Hewan *</label>
                        <input type="text" name="patient_name" value="{{ old('patient_name') }}" required class="form-input text-sm">
                    </div>
                    <div>
                        <label class="form-label">Spesies *</label>
                        <select name="species" required class="form-input text-sm">
                            @foreach($speciesOptions as $sKey => $sLabel)
                                <option value="{{ $sKey }}" {{ old('species', 'cat') === $sKey ? 'selected' : '' }}>{{ $sLabel }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="form-label">Jenis Kelamin *</label>
                        <select name="gender" required class="form-input text-sm">
                            <option value="male" {{ old('gender') === 'male' ? 'selected' : '' }}>Jantan</option>
                            <option value="female" {{ old('gender') === 'female' ? 'selected' : '' }}>Betina</option>
                            <option value="unknown" {{ old('gender', 'unknown') === 'unknown' ? 'selected' : '' }}>Tidak Diketahui</option>
                        </select>
                    </div>
                </div>

                <div class="grid sm:grid-cols-3 gap-4">
                    <div>
                        <label class="form-label">Ras / Breed</label>
                        <input type="text" name="breed" value="{{ old('breed') }}" class="form-input text-sm" placeholder="Domestik, Golden, Holland Lop...">
                    </div>
                    <div>
                        <label class="form-label">Perkiraan Umur / Label</label>
                        <input type="text" name="age_label" value="{{ old('age_label') }}" class="form-input text-sm" placeholder="Contoh: 1 tahun 3 bulan">
                    </div>
                    <div>
                        <label class="form-label">Warna / Ciri Fisik</label>
                        <input type="text" name="color" value="{{ old('color') }}" class="form-input text-sm">
                    </div>
                </div>

                <div class="grid sm:grid-cols-2 gap-4">
                    <div>
                        <label class="form-label">Riwayat Alergi</label>
                        <input type="text" name="allergies" value="{{ old('allergies') }}" class="form-input text-xs">
                    </div>
                    <div>
                        <label class="form-label">Riwayat Vaksin</label>
                        <input type="text" name="vaccine_history" value="{{ old('vaccine_history') }}" class="form-input text-xs">
                    </div>
                </div>

                @if($canLinkKtakumu)
                    <div class="p-3.5 rounded-xl bg-teal-50 border border-teal-200 space-y-1.5">
                        <label class="form-label text-teal-950">Tautkan ke KTAKuMu (Opsional - Fitur Bundling Premium)</label>
                        <input type="text" name="ktakumu_code" value="{{ old('ktakumu_code') }}" class="form-input text-xs font-mono" placeholder="Masukkan kode KTAKuMu / NIaKuMu jika pemilik sudah terdaftar di KucingMu">
                    </div>
                @endif
            </div>

            <div class="flex justify-end gap-3">
                <a href="{{ route('vetmu.patients.index') }}" class="button-secondary min-h-[44px] text-xs">Batal</a>
                <button type="submit" class="button-primary min-h-[44px] text-sm">Simpan Pasien Klinik</button>
            </div>
        </form>
    </div>
</x-vetmu-layout>
