<x-vetmu-layout>
    <div class="py-6 sm:py-8 max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
        <div class="bg-white rounded-2xl border border-slate-200 p-6 flex flex-col md:flex-row md:items-center justify-between gap-4">
            <div>
                <div class="text-xs font-bold uppercase tracking-wider text-teal-800">Manajemen Tim Klinik</div>
                <h1 class="font-outfit text-2xl font-bold text-slate-900 mt-1">Akun Dokter Hewan & Farmasi</h1>
                <p class="text-xs sm:text-sm text-slate-600 mt-1">Daftarkan akun dokter dan tenaga farmasi khusus untuk klinik Anda sesuai kuota paket.</p>
            </div>
            <div class="flex gap-3 text-xs">
                <div class="px-3.5 py-2 rounded-xl bg-slate-50 border border-slate-200">
                    Dokter: <strong>{{ $doctorCount }} / {{ $clinic->plan?->max_doctors ?? 'Bebas' }}</strong>
                </div>
                <div class="px-3.5 py-2 rounded-xl bg-slate-50 border border-slate-200">
                    Farmasi: <strong>{{ $pharmacistCount }} / {{ $clinic->plan?->max_pharmacists ?? 'Bebas' }}</strong>
                </div>
            </div>
        </div>

        <div class="grid lg:grid-cols-12 gap-6">
            <div class="lg:col-span-5 space-y-6">
                @if(!$clinic->isReadOnly())
                    <!-- Daftarkan Dokter / Farmasi -->
                    <form method="POST" action="{{ route('vetmu.team.store') }}" class="bg-white rounded-2xl border border-slate-200 p-6 space-y-4">
                        @csrf
                        <h2 class="font-outfit text-lg font-bold text-slate-900">+ Daftarkan Staf Klinik</h2>
                        <p class="text-xs text-slate-600">Jika email sudah pernah terdaftar di KucingMu, akun akan langsung ditautkan tanpa perlu mengisi kata sandi baru.</p>

                        <div>
                            <label for="clinic_role" class="form-label">Peran Staf *</label>
                            <select id="clinic_role" name="clinic_role" required class="form-input text-sm">
                                <option value="dokter">Dokter Hewan (Pemeriksa SOAP)</option>
                                <option value="farmasi">Tenaga Farmasi / Apoteker</option>
                            </select>
                        </div>

                        <div>
                            <label for="staff_name" class="form-label">Nama Lengkap *</label>
                            <input id="staff_name" type="text" name="name" value="{{ old('name') }}" required class="form-input text-sm">
                        </div>

                        <div class="grid sm:grid-cols-2 gap-3">
                            <div>
                                <label for="staff_email" class="form-label">Email Login *</label>
                                <input id="staff_email" type="email" name="email" value="{{ old('email') }}" required class="form-input text-sm">
                            </div>
                            <div>
                                <label for="staff_phone" class="form-label">No. HP</label>
                                <input id="staff_phone" type="text" name="phone" value="{{ old('phone') }}" class="form-input text-sm">
                            </div>
                        </div>

                        <div>
                            <label for="staff_password" class="form-label">Kata Sandi (wajib untuk akun baru)</label>
                            <input id="staff_password" type="password" name="password" minlength="8" class="form-input text-sm" placeholder="Minimal 8 karakter">
                        </div>

                        <div class="grid sm:grid-cols-2 gap-3">
                            <div>
                                <label for="license_number" class="form-label">No. STR / SIP / SIPA</label>
                                <input id="license_number" type="text" name="license_number" value="{{ old('license_number') }}" class="form-input text-xs">
                            </div>
                            <div>
                                <label for="specialization" class="form-label">Keterangan / Spesialisasi</label>
                                <input id="specialization" type="text" name="specialization" value="{{ old('specialization') }}" class="form-input text-xs" placeholder="Contoh: Bedah Hewan Kecil">
                            </div>
                        </div>

                        <button type="submit" class="button-primary w-full min-h-[44px] text-sm">Daftarkan ke Klinik</button>
                    </form>

                    <!-- Pengaturan Peran Klinis Owner (Solo Vet / Klinik Kecil) -->
                    <form method="POST" action="{{ route('vetmu.team.owner-capabilities') }}" class="bg-white rounded-2xl border border-slate-200 p-6 space-y-3 text-xs">
                        @csrf
                        <h3 class="font-outfit text-base font-bold text-slate-900">Peran Klinis Akun Owner</h3>
                        <p class="text-slate-600">Aktifkan jika Owner juga merangkap sebagai Dokter pemeriksa atau Farmasi (misalnya pada Praktik Mandiri).</p>
                        <label class="flex items-center gap-2 cursor-pointer text-slate-800 font-semibold">
                            <input type="checkbox" name="can_act_as_doctor" value="1" {{ $membership->can_act_as_doctor ? 'checked' : '' }} class="rounded text-teal-700">
                            <span>Owner dapat memeriksa & mengisi SOAP (Dokter)</span>
                        </label>
                        <label class="flex items-center gap-2 cursor-pointer text-slate-800 font-semibold">
                            <input type="checkbox" name="can_act_as_pharmacist" value="1" {{ $membership->can_act_as_pharmacist ? 'checked' : '' }} class="rounded text-teal-700">
                            <span>Owner dapat memproses antrean resep (Farmasi)</span>
                        </label>
                        <div>
                            <label class="form-label">No. SIP Owner (opsional)</label>
                            <input type="text" name="license_number" value="{{ $membership->license_number }}" class="form-input text-xs">
                        </div>
                        <button type="submit" class="button-secondary w-full min-h-[40px] text-xs">Simpan Peran Owner</button>
                    </form>
                @endif
            </div>

            <!-- Daftar Tim -->
            <div class="lg:col-span-7 bg-white rounded-2xl border border-slate-200 p-6 space-y-4">
                <h2 class="font-outfit text-lg font-bold text-slate-900">Daftar Anggota Klinik ({{ $members->count() }})</h2>
                <div class="divide-y divide-slate-200">
                    @foreach($members as $m)
                        <div class="py-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3 text-xs">
                            <div class="space-y-1">
                                <div class="flex items-center gap-2 flex-wrap">
                                    <span class="font-bold text-sm text-slate-900">{{ $m->user?->name }}</span>
                                    <span class="px-2 py-0.5 rounded bg-teal-50 text-teal-900 font-bold">{{ $m->role_label }}</span>
                                    @if(!$m->is_active)
                                        <span class="px-2 py-0.5 rounded bg-rose-100 text-rose-800 font-bold">Nonaktif</span>
                                    @endif
                                </div>
                                <div class="text-slate-600">{{ $m->user?->email }} @if($m->user?->phone) &bull; {{ $m->user->phone }} @endif</div>
                                @if($m->license_number || $m->specialization)
                                    <div class="text-slate-600">
                                        @if($m->license_number) SIP/STR: <span class="font-mono">{{ $m->license_number }}</span> @endif
                                        @if($m->specialization) &bull; {{ $m->specialization }} @endif
                                    </div>
                                @endif
                            </div>

                            @if(!$m->isOwner() && !$clinic->isReadOnly())
                                <form method="POST" action="{{ route('vetmu.team.toggle-status', $m) }}">
                                    @csrf
                                    <button type="submit" class="{{ $m->is_active ? 'btn-action-danger' : 'btn-action-primary' }} min-h-[38px]">
                                        {{ $m->is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                                    </button>
                                </form>
                            @endif
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    </div>
</x-vetmu-layout>
