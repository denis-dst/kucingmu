<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Daftar Klinik | VetMu by KucingMu</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet"
        href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Outfit:wght@500;600;700;800&display=swap">
    <style>
        [x-cloak] {
            display: none !important;
        }
    </style>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>

<body class="bg-slate-50 font-sans antialiased text-slate-800">
    <div class="min-h-screen grid lg:grid-cols-12">
        <div class="lg:col-span-5 bg-teal-900 text-white p-8 lg:p-12 flex flex-col justify-between">
            <div class="space-y-6">
                <a href="{{ route('vetmu.landing') }}" class="inline-flex items-center gap-2.5 text-white hover:opacity-90">
                    <div class="w-9 h-9 rounded-xl bg-white text-teal-900 font-outfit font-extrabold text-sm flex items-center justify-center">VM</div>
                    <span class="font-outfit font-bold text-lg">VetMu by KucingMu</span>
                </a>
                <h1 class="font-outfit text-2xl sm:text-3xl font-extrabold leading-snug">
                    Daftarkan Klinik Hewan atau Praktik Mandiri Anda
                </h1>
                <p class="text-sm text-teal-100 leading-relaxed">
                    Setelah mendaftar, paket <strong>{{ $trialPlan->name ?? 'Free Trial 7 Hari' }}</strong> langsung aktif selama {{ $trialPlan->duration_days ?? 7 }} hari. Anda dapat langsung mencatat pasien walk-in dan pemeriksaan SOAP.
                </p>
                <div class="p-4 rounded-xl bg-teal-800/80 border border-teal-700 text-xs text-teal-50 space-y-1.5">
                    <div class="font-bold">Kuota Masa Trial:</div>
                    <div>Maksimal Dokter: {{ $trialPlan->max_doctors ?? 1 }} akun</div>
                    <div>Maksimal Farmasi: {{ $trialPlan->max_pharmacists ?? 1 }} akun</div>
                </div>
            </div>
            <div class="pt-8 text-xs text-teal-200">
                Sudah punya akun klinik? <a href="{{ route('vetmu.login') }}" class="underline font-bold text-white">Masuk di sini</a>
            </div>
        </div>

        <div class="lg:col-span-7 bg-white p-6 sm:p-10 lg:p-14 flex items-center justify-center">
            <div class="w-full max-w-xl space-y-6">
                <div>
                    <h2 class="font-outfit text-2xl font-bold text-slate-900">Formulir Pendaftaran Klinik</h2>
                    <p class="text-xs sm:text-sm text-slate-600 mt-1">
                        @auth
                            Anda masuk sebagai <strong>{{ Auth::user()->name }}</strong> ({{ Auth::user()->email }}). Lengkapi profil klinik di bawah ini.
                        @else
                            Lengkapi data akun Owner Klinik dan profil klinik Anda.
                        @endauth
                    </p>
                </div>

                @if($errors->any())
                    <div class="p-4 rounded-xl bg-rose-50 border border-rose-200 text-xs text-rose-900 space-y-1">
                        @foreach($errors->all() as $err)
                            <div>{{ $err }}</div>
                        @endforeach
                    </div>
                @endif

                <form method="POST" action="{{ route('vetmu.register.store') }}" class="space-y-5" x-data="{ clinicType: '{{ old('clinic_type', 'clinic') }}' }">
                    @csrf

                    @guest
                        <div class="p-4 rounded-xl bg-slate-50 border border-slate-200 space-y-4">
                            <div class="text-xs font-bold uppercase tracking-wider text-slate-700">Data Akun Owner Klinik</div>
                            <div class="grid sm:grid-cols-2 gap-4">
                                <div>
                                    <label for="name" class="form-label">Nama Lengkap Owner *</label>
                                    <input id="name" type="text" name="name" value="{{ old('name') }}" required class="form-input">
                                </div>
                                <div>
                                    <label for="phone" class="form-label">No. HP / WhatsApp Owner *</label>
                                    <input id="phone" type="text" name="phone" value="{{ old('phone') }}" required class="form-input">
                                </div>
                            </div>
                            <div>
                                <label for="email" class="form-label">Email Login *</label>
                                <input id="email" type="email" name="email" value="{{ old('email') }}" required class="form-input">
                            </div>
                            <div class="grid sm:grid-cols-2 gap-4">
                                <div>
                                    <label for="password" class="form-label">Kata Sandi *</label>
                                    <input id="password" type="password" name="password" required minlength="8" class="form-input">
                                </div>
                                <div>
                                    <label for="password_confirmation" class="form-label">Ulangi Kata Sandi *</label>
                                    <input id="password_confirmation" type="password" name="password_confirmation" required minlength="8" class="form-input">
                                </div>
                            </div>
                        </div>
                    @endguest

                    <div class="p-4 rounded-xl bg-slate-50 border border-slate-200 space-y-4">
                        <div class="text-xs font-bold uppercase tracking-wider text-slate-700">Profil Klinik atau Praktik Veteriner</div>
                        <div class="grid sm:grid-cols-2 gap-4">
                            <div>
                                <label for="clinic_name" class="form-label">Nama Klinik / Praktik *</label>
                                <input id="clinic_name" type="text" name="clinic_name" value="{{ old('clinic_name') }}" required class="form-input" placeholder="Contoh: Klinik Hewan Sehat">
                            </div>
                            <div>
                                <label for="clinic_type" class="form-label">Jenis Layanan *</label>
                                <select id="clinic_type" name="clinic_type" x-model="clinicType" class="form-input">
                                    <option value="clinic">Klinik Hewan (Multi-Staf)</option>
                                    <option value="independent_vet">Praktik Mandiri Veteriner</option>
                                </select>
                            </div>
                        </div>
                        <div class="grid sm:grid-cols-2 gap-4">
                            <div>
                                <label for="clinic_phone" class="form-label">Telepon Klinik *</label>
                                <input id="clinic_phone" type="text" name="clinic_phone" value="{{ old('clinic_phone') }}" required class="form-input">
                            </div>
                            @include('vetmu.partials._city-autocomplete', [
                                'fieldName' => 'clinic_city',
                                'fieldId' => 'clinic_city',
                                'label' => 'Kabupaten / Kota *',
                                'regencies' => $regencies,
                                'value' => old('clinic_city'),
                            ])
                        </div>
                        <div class="grid sm:grid-cols-2 gap-4">
                            <div>
                                <label for="sip_number" class="form-label">Nomor SIP / Izin Praktik (Opsional)</label>
                                <input id="sip_number" type="text" name="sip_number" value="{{ old('sip_number') }}" class="form-input">
                            </div>
                            <div>
                                <label for="clinic_address" class="form-label">Alamat Lengkap (Opsional)</label>
                                <input id="clinic_address" type="text" name="clinic_address" value="{{ old('clinic_address') }}" class="form-input">
                            </div>
                        </div>

                        <div class="pt-2 space-y-2 text-xs text-slate-700">
                            <label class="flex items-center gap-2 min-h-[36px] cursor-pointer">
                                <input type="checkbox" name="owner_acts_as_doctor" value="1" checked class="rounded text-teal-700 focus:ring-teal-600">
                                <span>Owner juga bertugas sebagai Dokter pemeriksa (SOAP)</span>
                            </label>
                            <label class="flex items-center gap-2 min-h-[36px] cursor-pointer">
                                <input type="checkbox" name="owner_acts_as_pharmacist" value="1" checked class="rounded text-teal-700 focus:ring-teal-600">
                                <span>Owner juga bertugas mengelola penyerahan resep Farmasi</span>
                            </label>
                        </div>
                    </div>

                    <button type="submit" class="button-primary w-full min-h-[48px] text-sm">
                        Daftar & Aktifkan Trial Gratis {{ $trialPlan->duration_days ?? 7 }} Hari
                    </button>
                </form>
            </div>
        </div>
    </div>
</body>

</html>
