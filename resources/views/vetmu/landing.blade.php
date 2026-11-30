<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>VetMu by KucingMu. Aplikasi Veteriner SaaS untuk Klinik Hewan</title>
    <meta name="description" content="VetMu by KucingMu adalah aplikasi veteriner SaaS untuk klinik hewan dan praktik mandiri: Rekam Medis SOAP 5-langkah, resep elektronik & racikan, farmasi, manajemen tarif layanan, dan kasir klinik.">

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

<body class="bg-slate-50 font-sans antialiased text-slate-800" x-data="{ mobileMenuOpen: false, previewStep: 1 }">
    <a href="#konten-utama"
        class="sr-only focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:z-[100] focus:px-4 focus:py-2 focus:bg-teal-800 focus:text-white focus:rounded-md focus:font-semibold">
        Lewati ke konten utama
    </a>

    <!-- Header Navigasi Publik -->
    <header class="sticky top-0 z-40 bg-white border-b border-slate-200">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 h-16 flex items-center justify-between gap-4">
            <a href="{{ route('vetmu.landing') }}" class="flex items-center gap-2.5 focus-visible:ring-2 focus-visible:ring-teal-700 rounded-lg p-1 shrink-0">
                <div class="w-9 h-9 rounded-xl bg-teal-800 text-white font-outfit font-extrabold text-sm flex items-center justify-center">
                    VM
                </div>
                <div>
                    <div class="font-outfit font-extrabold text-teal-900 text-base leading-none">VetMu by KucingMu</div>
                    <div class="text-[11px] font-medium text-slate-600 mt-0.5">Aplikasi Veteriner SaaS untuk Klinik Hewan</div>
                </div>
            </a>

            <nav class="hidden md:flex items-center gap-6 text-sm font-semibold text-slate-700" aria-label="Navigasi VetMu">
                <a href="#alur-klinik" class="hover:text-teal-800 focus-visible:ring-2 focus-visible:ring-teal-700 rounded px-1 py-1">Alur Klinik</a>
                <a href="#fitur-inti" class="hover:text-teal-800 focus-visible:ring-2 focus-visible:ring-teal-700 rounded px-1 py-1">Fitur Utama</a>
                <a href="#paket-langganan" class="hover:text-teal-800 focus-visible:ring-2 focus-visible:ring-teal-700 rounded px-1 py-1">Paket & Harga</a>
                <a href="{{ url('/') }}" class="text-slate-600 hover:text-teal-800 focus-visible:ring-2 focus-visible:ring-teal-700 rounded px-1 py-1">Beranda KucingMu</a>
            </nav>

            <div class="hidden md:flex items-center gap-2.5 shrink-0">
                @auth
                    @if(Auth::user()->hasVetClinicAccess())
                        <a href="{{ route('vetmu.dashboard') }}" class="button-primary min-h-[44px] text-xs px-4 py-2">
                            Masuk Ruang Klinik
                        </a>
                    @else
                        <a href="{{ route('vetmu.register') }}" class="button-primary min-h-[44px] text-xs px-4 py-2">
                            Aktifkan Trial Gratis 7 Hari
                        </a>
                    @endif
                @else
                    <a href="{{ route('vetmu.login') }}" class="button-secondary min-h-[44px] text-xs px-4 py-2">
                        Masuk Klinik
                    </a>
                    <a href="{{ route('vetmu.register') }}" class="button-primary min-h-[44px] text-xs px-4 py-2">
                        Aktifkan Trial Gratis 7 Hari
                    </a>
                @endauth
            </div>

            <button type="button" @click="mobileMenuOpen = !mobileMenuOpen"
                class="md:hidden min-h-[44px] min-w-[44px] flex items-center justify-center gap-1.5 px-2.5 rounded-xl border border-slate-300 text-slate-700 hover:bg-slate-100 focus-visible:ring-2 focus-visible:ring-teal-700"
                aria-label="Menu navigasi">
                <span class="text-xs font-semibold">Menu</span>
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16" />
                </svg>
            </button>
        </div>

        <div x-show="mobileMenuOpen" x-cloak class="md:hidden border-t border-slate-200 bg-white px-4 py-4 space-y-2">
            <a href="#alur-klinik" @click="mobileMenuOpen = false" class="block min-h-[44px] py-2.5 px-3 rounded-xl text-sm font-semibold text-slate-700 hover:bg-slate-100">Alur Klinik</a>
            <a href="#fitur-inti" @click="mobileMenuOpen = false" class="block min-h-[44px] py-2.5 px-3 rounded-xl text-sm font-semibold text-slate-700 hover:bg-slate-100">Fitur Utama</a>
            <a href="#paket-langganan" @click="mobileMenuOpen = false" class="block min-h-[44px] py-2.5 px-3 rounded-xl text-sm font-semibold text-slate-700 hover:bg-slate-100">Paket & Harga</a>
            <a href="{{ url('/') }}" class="block min-h-[44px] py-2.5 px-3 rounded-xl text-sm font-semibold text-slate-700 hover:bg-slate-100">Beranda KucingMu</a>
            <div class="pt-2 border-t border-slate-200 flex flex-col gap-2">
                <a href="{{ route('vetmu.login') }}" class="button-secondary min-h-[44px] w-full text-center">Masuk Klinik</a>
                <a href="{{ route('vetmu.register') }}" class="button-primary min-h-[44px] w-full text-center">Aktifkan Trial Gratis 7 Hari</a>
            </div>
        </div>
    </header>

    <main id="konten-utama" tabindex="-1" class="focus:outline-none">
        <!-- Hero Section: Asimetris dengan Simulasi Interaktif 5-Langkah SOAP -->
        <section class="bg-white border-b border-slate-200">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-12 lg:py-20 grid lg:grid-cols-12 gap-10 lg:gap-12 items-center">
                <div class="lg:col-span-6 space-y-6">
                    <div class="text-xs font-bold uppercase tracking-wider text-teal-800">
                        VetMu by KucingMu
                    </div>
                    <h1 class="font-outfit text-3xl sm:text-4xl lg:text-5xl font-extrabold text-slate-900 leading-tight tracking-tight">
                        Rekam Medis SOAP, Farmasi, dan Kasir Klinik Hewan dalam Satu Alur Kerja.
                    </h1>
                    <p class="text-base sm:text-lg text-slate-700 leading-relaxed max-w-xl">
                        Dirancang untuk klinik hewan dan praktik mandiri veteriner di Indonesia. Terima pasien walk-in semua jenis hewan, catat pemeriksaan SOAP 5-langkah, kirim resep elektronik ke farmasi, dan kelola biaya tindakan serta resep dari akun Owner Klinik.
                    </p>

                    <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-3 pt-1">
                        <a href="{{ route('vetmu.register') }}" class="button-primary min-h-[48px] px-6 py-3 text-sm text-center">
                            Aktifkan Trial Gratis {{ $trialPlan->duration_days ?? 7 }} Hari
                        </a>
                        <a href="#alur-klinik" class="button-secondary min-h-[48px] px-6 py-3 text-sm text-center">
                            Lihat Alur Kerja Klinik
                        </a>
                    </div>

                    <div class="pt-2 text-xs text-slate-700 flex flex-wrap gap-x-5 gap-y-2 font-medium">
                        <span>Pasien walk-in multi-spesies tanpa syarat KTAKuMu</span>
                        <span>Pemisahan peran Owner, Dokter, dan Farmasi</span>
                        <span>Pembayaran manual dan siap modul Xendit</span>
                    </div>
                </div>

                <!-- Interactive Real SOAP Stepper Preview -->
                <div class="lg:col-span-6">
                    <div class="rounded-2xl border border-slate-200 bg-slate-50 p-4 sm:p-6 shadow-md space-y-4">
                        <div class="flex items-center justify-between gap-2 pb-3 border-b border-slate-200">
                            <div>
                                <div class="text-xs font-bold text-slate-900">Simulasi Workspace SOAP 5-Langkah</div>
                                <div class="text-xs text-slate-600">Klik tab langkah untuk melihat struktur pencatatan klinis</div>
                            </div>
                            <span class="px-2.5 py-1 rounded-md bg-teal-800 text-white text-xs font-bold">SOAP</span>
                        </div>

                        <div class="grid grid-cols-5 gap-1.5" role="tablist" aria-label="Simulasi langkah SOAP">
                            @foreach([1 => '1. Subj', 2 => '2. Obj', 3 => '3. Assm', 4 => '4. Plan', 5 => '5. Final'] as $stepNum => $stepLabel)
                                <button type="button" role="tab" @click="previewStep = {{ $stepNum }}"
                                    :aria-selected="previewStep === {{ $stepNum }}"
                                    :class="previewStep === {{ $stepNum }} ? 'bg-teal-700 text-white font-bold' : 'bg-white text-slate-700 border border-slate-200 hover:bg-slate-100 font-semibold'"
                                    class="min-h-[44px] px-2 py-2 rounded-lg text-xs transition focus-visible:ring-2 focus-visible:ring-teal-700">
                                    {{ $stepLabel }}
                                </button>
                            @endforeach
                        </div>

                        <div class="bg-white rounded-xl border border-slate-200 p-4 space-y-2.5 min-h-[190px]">
                            <div x-show="previewStep === 1">
                                <div class="text-xs font-bold text-teal-800 uppercase">Langkah 1: Subjective (Anamnesa)</div>
                                <p class="text-sm font-bold text-slate-900 mt-1">Keluhan Utama, Onset, dan Riwayat Fisiologis</p>
                                <p class="text-xs text-slate-700 mt-1 leading-relaxed">
                                    Mencatat keluhan pemilik, kapan gejala muncul, nafsu makan/minum, BAK/BAB, riwayat obat, alergi, status vaksinasi, dan klarifikasi dokter.
                                </p>
                            </div>
                            <div x-show="previewStep === 2" x-cloak>
                                <div class="text-xs font-bold text-teal-800 uppercase">Langkah 2: Objective (Pemeriksaan Fisik)</div>
                                <p class="text-sm font-bold text-slate-900 mt-1">Tanda Vital dan Pemeriksaan Sistem Organ</p>
                                <p class="text-xs text-slate-700 mt-1 leading-relaxed">
                                    Mendukung pasien multi-spesies (berat badan hingga 150 kg, suhu rektal, HR, RR, BCS, mukosa, CRT) serta 9 sistem organ mulai dari mata hingga urogenital.
                                </p>
                            </div>
                            <div x-show="previewStep === 3" x-cloak>
                                <div class="text-xs font-bold text-teal-800 uppercase">Langkah 3: Assessment (Diagnosis)</div>
                                <p class="text-sm font-bold text-slate-900 mt-1">Diagnosis Utama, Kepastian, dan Banding</p>
                                <p class="text-xs text-slate-700 mt-1 leading-relaxed">
                                    Menetapkan diagnosis utama dengan status Suspected, Provisional, atau Confirmed, tingkat keparahan, penalaran klinis, serta diagnosis banding.
                                </p>
                            </div>
                            <div x-show="previewStep === 4" x-cloak>
                                <div class="text-xs font-bold text-teal-800 uppercase">Langkah 4: Plan, Tindakan & Resep Elektronik</div>
                                <p class="text-sm font-bold text-slate-900 mt-1">Tindakan Berbayar + Resep Reguler, Racikan, atau Manual</p>
                                <p class="text-xs text-slate-700 mt-1 leading-relaxed">
                                    Dokter memilih tindakan dari katalog tarif klinik dan menyusun resep reguler, racikan veteriner, salin resep, atau resep manual. Rincian otomatis masuk ke draf tagihan Owner.
                                </p>
                            </div>
                            <div x-show="previewStep === 5" x-cloak>
                                <div class="text-xs font-bold text-teal-800 uppercase">Langkah 5: Review, Finalisasi & Audit Trail</div>
                                <p class="text-sm font-bold text-slate-900 mt-1">Kunci Rekam Medis, Terbitkan Resep & Cetak Lembar Klinis</p>
                                <p class="text-xs text-slate-700 mt-1 leading-relaxed">
                                    Setelah difinalisasi, resep masuk ke antrean Farmasi klinik, tagihan berstatus menunggu pembayaran di Kasir Owner, dan setiap koreksi tercatat sebagai amendemen resmi.
                                </p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <!-- Alur Kerja Klinik (4 Tahap Operasional Nyata) -->
        <section id="alur-klinik" class="py-14 lg:py-20 bg-slate-50 border-b border-slate-200">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-10">
                <div class="max-w-2xl">
                    <div class="text-xs font-bold uppercase tracking-wider text-teal-800">Alur Operasional Klinik</div>
                    <h2 class="font-outfit text-2xl sm:text-3xl font-extrabold text-slate-900 mt-1">
                        Dari Pendaftaran Walk-In hingga Kwitansi Lunas
                    </h2>
                    <p class="text-sm sm:text-base text-slate-700 mt-2 leading-relaxed">
                        Setiap peran bekerja di ruangnya masing-masing dalam satu database klinik yang terisolasi dari klinik lain.
                    </p>
                </div>

                <div class="grid sm:grid-cols-2 lg:grid-cols-4 gap-5">
                    <div class="bg-white rounded-2xl border border-slate-200 p-6 space-y-2.5">
                        <div class="text-xs font-bold text-teal-800">01. Pasien Walk-In</div>
                        <h3 class="font-outfit font-bold text-base text-slate-900">Semua Jenis Hewan</h3>
                        <p class="text-xs sm:text-sm text-slate-700 leading-relaxed">
                            Catat pemilik dan hewan pasien baru (kucing, anjing, kelinci, burung, reptil) tanpa wajib punya akun atau KTAKuMu.
                        </p>
                    </div>

                    <div class="bg-white rounded-2xl border border-slate-200 p-6 space-y-2.5">
                        <div class="text-xs font-bold text-teal-800">02. Pemeriksaan Dokter</div>
                        <h3 class="font-outfit font-bold text-base text-slate-900">SOAP 5-Langkah</h3>
                        <p class="text-xs sm:text-sm text-slate-700 leading-relaxed">
                            Dokter mencatat S-O-A-P, tindakan klinik, dan resep reguler/racikan hingga finalisasi dengan rekam jejak audit lengkap.
                        </p>
                    </div>

                    <div class="bg-white rounded-2xl border border-slate-200 p-6 space-y-2.5">
                        <div class="text-xs font-bold text-teal-800">03. Penyiapan Farmasi</div>
                        <h3 class="font-outfit font-bold text-base text-slate-900">Antrean Resep & Stok</h3>
                        <p class="text-xs sm:text-sm text-slate-700 leading-relaxed">
                            Tenaga farmasi menerima resep terbit dokter, menyiapkan obat jadi maupun racikan, lalu menandai obat sudah diserahkan.
                        </p>
                    </div>

                    <div class="bg-white rounded-2xl border border-slate-200 p-6 space-y-2.5">
                        <div class="text-xs font-bold text-teal-800">04. Kasir Owner Klinik</div>
                        <h3 class="font-outfit font-bold text-base text-slate-900">Tarif & Kwitansi PDF</h3>
                        <p class="text-xs sm:text-sm text-slate-700 leading-relaxed">
                            Hanya Owner Klinik yang mengatur tarif layanan, harga obat, diskon, pelunasan tagihan, dan laporan omzet harian/bulanan.
                        </p>
                    </div>
                </div>
            </div>
        </section>

        <!-- Fitur Inti: Layout Bervariasi (Split Editorial, bukan grid kartu seragam) -->
        <section id="fitur-inti" class="py-14 lg:py-20 bg-white border-b border-slate-200">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 grid lg:grid-cols-12 gap-10 items-start">
                <div class="lg:col-span-5 space-y-4">
                    <div class="text-xs font-bold uppercase tracking-wider text-teal-800">Kontrol Penuh Klinik</div>
                    <h2 class="font-outfit text-2xl sm:text-3xl font-extrabold text-slate-900">
                        Cocok untuk Praktik Mandiri maupun Klinik Multi-Staf
                    </h2>
                    <p class="text-sm sm:text-base text-slate-700 leading-relaxed">
                        Dokter hewan praktik mandiri dapat mengaktifkan peran Dokter dan Farmasi sekaligus dalam 1 akun Owner, sementara klinik yang lebih besar dapat mendaftarkan akun terpisah untuk tim dokter dan apoteker.
                    </p>
                    <div class="p-4 rounded-2xl bg-amber-50 border border-amber-200 text-xs sm:text-sm text-amber-950 leading-relaxed">
                        <strong>Nilai Tambah Ekosistem KucingMu:</strong> Pada paket Premium, klinik dapat menautkan pasien kucing ke akun Member/KTAKuMu pemiliknya sehingga ringkasan hasil pemeriksaan tampil langsung di akun KucingMu pemilik.
                    </div>
                </div>

                <div class="lg:col-span-7 divide-y divide-slate-200 border border-slate-200 rounded-2xl bg-slate-50">
                    <div class="p-5 sm:p-6">
                        <h3 class="font-outfit font-bold text-base text-slate-900">Isolasi Data Antar Klinik</h3>
                        <p class="text-xs sm:text-sm text-slate-700 mt-1">
                            Data pasien, riwayat medis, salin resep, daftar obat, dan laporan omzet dipisahkan ketat per klinik dan tidak bercampur dengan operasional internal komunitas KucingMu.
                        </p>
                    </div>
                    <div class="p-5 sm:p-6">
                        <h3 class="font-outfit font-bold text-base text-slate-900">Master Biaya Layanan, Obat, & Jasa Racik</h3>
                        <p class="text-xs sm:text-sm text-slate-700 mt-1">
                            Owner menentukan harga jasa konsultasi, vaksinasi, bedah, rawat inap, harga obat per satuan, dan biaya racikan apotek. Impor cepat dari katalog obat referensi juga tersedia.
                        </p>
                    </div>
                    <div class="p-5 sm:p-6">
                        <h3 class="font-outfit font-bold text-base text-slate-900">Mode Read-Only Aman Saat Paket Berakhir</h3>
                        <p class="text-xs sm:text-sm text-slate-700 mt-1">
                            Jika masa berlaku trial atau langganan habis, riwayat rekam medis dan kwitansi lama tetap dapat dibuka serta dicetak agar dokumentasi klinis tidak terputus.
                        </p>
                    </div>
                </div>
            </div>
        </section>

        <!-- Paket Langganan Dinamis (Dari Pengaturan Superadmin) -->
        <section id="paket-langganan" class="py-14 lg:py-20 bg-slate-50">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-10">
                <div class="max-w-2xl">
                    <div class="text-xs font-bold uppercase tracking-wider text-teal-800">Paket Berlangganan</div>
                    <h2 class="font-outfit text-2xl sm:text-3xl font-extrabold text-slate-900 mt-1">
                        Mulai dengan Trial Gratis, Upgrade Saat Klinik Siap
                    </h2>
                    <p class="text-sm sm:text-base text-slate-700 mt-2">
                        Daftar kuota akun dan fitur pada tabel di bawah mengikuti konfigurasi aktif dari pengelola VetMu by KucingMu. Pembayaran mendukung transfer manual dan modul Xendit.
                    </p>
                </div>

                <div class="grid md:grid-cols-{{ max(1, min(3, $plans->count())) }} gap-6">
                    @foreach($plans as $plan)
                        <div class="bg-white rounded-2xl border {{ $plan->is_featured ? 'border-teal-700 ring-2 ring-teal-700/15' : 'border-slate-200' }} p-6 flex flex-col justify-between space-y-6">
                            <div class="space-y-4">
                                <div class="flex items-start justify-between gap-2">
                                    <div>
                                        <h3 class="font-outfit text-xl font-bold text-slate-900">{{ $plan->name }}</h3>
                                        <p class="text-xs text-slate-600 mt-1">{{ $plan->description }}</p>
                                    </div>
                                    @if($plan->is_featured)
                                        <span class="px-2.5 py-1 rounded-md bg-teal-800 text-white text-[11px] font-bold shrink-0">Rekomendasi</span>
                                    @endif
                                </div>

                                <div class="pt-2 border-t border-slate-100">
                                    <div class="font-outfit text-3xl font-extrabold text-slate-900">{{ $plan->formatted_price }}</div>
                                    <div class="text-xs text-slate-600 mt-0.5">Masa aktif {{ $plan->duration_days }} hari</div>
                                </div>

                                <div class="p-3 rounded-xl bg-slate-50 border border-slate-200 text-xs text-slate-800 space-y-1.5">
                                    <div>Kuota Dokter: <strong>{{ $plan->max_doctors ? $plan->max_doctors . ' akun' : 'Tidak dibatasi' }}</strong></div>
                                    <div>Kuota Farmasi: <strong>{{ $plan->max_pharmacists ? $plan->max_pharmacists . ' akun' : 'Tidak dibatasi' }}</strong></div>
                                    <div>Rekam Medis / Bulan: <strong>{{ $plan->max_records_per_month ? $plan->max_records_per_month . ' rekam medis' : 'Tidak dibatasi' }}</strong></div>
                                </div>

                                <ul class="space-y-2 text-xs text-slate-700">
                                    @foreach($featureDefinitions as $fKey => $fMeta)
                                        @php $enabled = $plan->hasFeature($fKey); @endphp
                                        <li class="flex items-start gap-2">
                                            <span class="font-bold {{ $enabled ? 'text-teal-800' : 'text-slate-400' }}">
                                                {{ $enabled ? '[Ya]' : '[Tidak]' }}
                                            </span>
                                            <span class="{{ $enabled ? 'text-slate-800 font-medium' : 'text-slate-500 line-through' }}">
                                                {{ $fMeta['label'] }}
                                            </span>
                                        </li>
                                    @endforeach
                                </ul>
                            </div>

                            <a href="{{ route('vetmu.register') }}"
                                class="{{ $plan->is_featured ? 'button-primary' : 'button-secondary' }} min-h-[44px] w-full text-center text-xs">
                                {{ $plan->is_trial ? 'Aktifkan Trial Gratis ' . $plan->duration_days . ' Hari' : 'Daftar & Pilih ' . $plan->name }}
                            </a>
                        </div>
                    @endforeach
                </div>
            </div>
        </section>
    </main>

    <footer class="bg-white border-t border-slate-200 py-8">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 flex flex-col sm:flex-row items-center justify-between gap-4 text-xs text-slate-700">
            <div>
                <strong class="text-slate-900">VetMu by KucingMu</strong>. Aplikasi Veteriner SaaS untuk Klinik Hewan.
            </div>
            <div class="flex items-center gap-5 font-medium">
                <a href="{{ url('/') }}" class="hover:text-teal-800 underline">Portal KucingMu</a>
                <a href="{{ route('privacy.policy') }}" class="hover:text-teal-800 underline">Kebijakan Privasi</a>
                <a href="{{ route('contact.index') }}" class="hover:text-teal-800 underline">Hubungi Kami</a>
            </div>
        </div>
    </footer>
</body>

</html>
