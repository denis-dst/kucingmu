<x-vetmu-layout>
    <div class="py-6 sm:py-8 max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
        <div class="bg-white rounded-2xl border border-slate-200 p-6">
            <div class="text-xs font-bold uppercase tracking-wider text-teal-800">Pengaturan Klinik</div>
            <h1 class="font-outfit text-2xl font-bold text-slate-900 mt-1">Profil & Kop Cetak {{ $clinic->name }}</h1>
            <p class="text-xs sm:text-sm text-slate-600 mt-1">Informasi ini tampil pada lembar cetak Rekam Medis SOAP dan Kwitansi Pembayaran Klinik.</p>
        </div>

        <form method="POST" action="{{ route('vetmu.settings.update') }}" enctype="multipart/form-data" class="bg-white rounded-2xl border border-slate-200 p-6 space-y-5">
            @csrf
            @method('PUT')

            <div class="grid sm:grid-cols-2 gap-4">
                <div>
                    <label for="name" class="form-label">Nama Klinik / Praktik *</label>
                    <input id="name" type="text" name="name" value="{{ old('name', $clinic->name) }}" required class="form-input">
                </div>
                <div>
                    <label for="clinic_type" class="form-label">Jenis Layanan *</label>
                    <select id="clinic_type" name="clinic_type" class="form-input">
                        <option value="clinic" {{ $clinic->clinic_type === 'clinic' ? 'selected' : '' }}>Klinik Hewan</option>
                        <option value="independent_vet" {{ $clinic->clinic_type === 'independent_vet' ? 'selected' : '' }}>Praktik Mandiri Veteriner</option>
                    </select>
                </div>
            </div>

            <div class="grid sm:grid-cols-3 gap-4">
                <div>
                    <label for="phone" class="form-label">Telepon / WhatsApp *</label>
                    <input id="phone" type="text" name="phone" value="{{ old('phone', $clinic->phone) }}" required class="form-input">
                </div>
                <div>
                    <label for="email" class="form-label">Email Klinik</label>
                    <input id="email" type="email" name="email" value="{{ old('email', $clinic->email) }}" class="form-input">
                </div>
                @include('vetmu.partials._city-autocomplete', [
                    'fieldName' => 'city',
                    'fieldId' => 'city',
                    'label' => 'Kabupaten / Kota *',
                    'regencies' => $regencies,
                    'value' => old('city', $clinic->city),
                ])
            </div>

            <div class="grid sm:grid-cols-2 gap-4">
                <div>
                    <label for="sip_number" class="form-label">Nomor Izin / SIP Klinik</label>
                    <input id="sip_number" type="text" name="sip_number" value="{{ old('sip_number', $clinic->sip_number) }}" class="form-input">
                </div>
                <div>
                    <label for="logo" class="form-label">Logo Klinik (untuk kop cetak)</label>
                    <input id="logo" type="file" name="logo" accept="image/*" class="form-input text-xs">
                    @if($clinic->logo_url)
                        <img src="{{ $clinic->logo_url }}" alt="Logo {{ $clinic->name }}" class="h-12 w-auto mt-2 rounded border border-slate-200 p-1">
                    @endif
                </div>
            </div>

            <div>
                <label for="address" class="form-label">Alamat Lengkap</label>
                <textarea id="address" name="address" rows="2" class="form-input">{{ old('address', $clinic->address) }}</textarea>
            </div>

            <div>
                <label for="letterhead_notes" class="form-label">Catatan Footer Cetak (Jam Operasional / Info)</label>
                <textarea id="letterhead_notes" name="letterhead_notes" rows="2" class="form-input" placeholder="Contoh: Buka Senin-Sabtu 09.00-20.00 WIB">{{ old('letterhead_notes', $clinic->letterhead_notes) }}</textarea>
            </div>

            <div class="flex justify-end">
                <button type="submit" class="button-primary min-h-[44px] text-sm">Simpan Profil Klinik</button>
            </div>
        </form>
    </div>
</x-vetmu-layout>
