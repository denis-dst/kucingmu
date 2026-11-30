<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ?? ($vetClinic->name ?? 'VetMu') . ' | VetMu by KucingMu' }}</title>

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

<body class="font-sans antialiased text-slate-800 bg-slate-50 min-h-screen" x-data="{
        sidebarOpen: window.innerWidth >= 1024 ? (localStorage.getItem('vetmu_sidebar_open') === null ? true : localStorage.getItem('vetmu_sidebar_open') === 'true') : false,
        mobileSidebarOpen: false,
        toggleSidebar() {
            if (window.innerWidth >= 1024) {
                this.sidebarOpen = !this.sidebarOpen;
                localStorage.setItem('vetmu_sidebar_open', this.sidebarOpen);
            } else {
                this.mobileSidebarOpen = !this.mobileSidebarOpen;
            }
        }
    }" @resize.window="if (window.innerWidth >= 1024) { mobileSidebarOpen = false; }" @keydown.escape.window="mobileSidebarOpen = false">

    <a href="#vetmu-main"
        class="sr-only focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:z-[100] focus:px-4 focus:py-2 focus:bg-teal-800 focus:text-white focus:rounded-md focus:shadow-md focus:font-semibold">
        Lewati ke konten utama
    </a>

    @php
        $authUser = Auth::user();
        $isOwner = $vetMembership->isOwner();
        $canSoap = $vetMembership->canAccessSoap();
        $canPharmacy = $vetMembership->canAccessPharmacy();
        $isReadOnly = $vetClinic->isReadOnly();
    @endphp

    <div class="min-h-screen bg-slate-50 flex flex-row">
        <!-- Mobile Sidebar Backdrop -->
        <div x-show="mobileSidebarOpen" x-cloak @click="mobileSidebarOpen = false"
            class="fixed inset-0 bg-slate-900/60 z-40 lg:hidden" aria-hidden="true"></div>

        <!-- VetMu Clinic Sidebar -->
        <aside :class="{
                'translate-x-0 shadow-2xl': mobileSidebarOpen,
                '-translate-x-full': !mobileSidebarOpen,
                'lg:translate-x-0 lg:w-64': sidebarOpen,
                'lg:-translate-x-full lg:w-0 lg:border-r-0 lg:overflow-hidden': !sidebarOpen
            }"
            class="fixed inset-y-0 left-0 z-50 w-72 max-w-[85vw] -translate-x-full bg-white border-r border-slate-200 flex flex-col justify-between transition-transform lg:transition-all duration-200 lg:sticky lg:top-0 lg:h-screen lg:w-64 lg:translate-x-0 shrink-0"
            aria-label="Navigasi Klinik VetMu">

            <div class="flex-1 flex flex-col min-h-0 overflow-y-auto">
                <div class="h-16 flex items-center justify-between px-5 border-b border-slate-100 shrink-0">
                    <a href="{{ route('vetmu.dashboard') }}" class="flex items-center gap-2.5 focus-visible:ring-2 focus-visible:ring-teal-700 rounded-lg p-1">
                        <div class="w-9 h-9 rounded-xl bg-teal-800 text-white font-outfit font-extrabold text-sm flex items-center justify-center shrink-0">
                            VM
                        </div>
                        <div class="min-w-0">
                            <div class="font-outfit font-extrabold text-teal-900 text-base leading-none">VetMu</div>
                            <div class="text-[11px] font-semibold text-slate-600 mt-0.5 truncate">by KucingMu</div>
                        </div>
                    </a>
                    <button @click="mobileSidebarOpen = false" type="button"
                        class="lg:hidden min-h-[44px] min-w-[44px] flex items-center justify-center rounded-xl text-slate-600 hover:bg-slate-100 focus-visible:ring-2 focus-visible:ring-teal-700"
                        aria-label="Tutup Menu">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>

                <!-- Active Clinic Context Card -->
                <div class="mx-3 my-3 p-3 rounded-2xl bg-slate-50 border border-slate-200 space-y-2">
                    <div class="flex items-start justify-between gap-2">
                        <div class="min-w-0">
                            <div class="text-[11px] font-semibold text-slate-600">Klinik Aktif</div>
                            <div class="text-xs font-bold text-slate-900 truncate">{{ $vetClinic->name }}</div>
                        </div>
                        <span class="px-2 py-0.5 rounded-md text-[10px] font-bold shrink-0 {{ $isReadOnly ? 'bg-rose-100 text-rose-800' : ($vetClinic->isTrial() ? 'bg-amber-100 text-amber-900' : 'bg-teal-100 text-teal-900') }}">
                            {{ $isReadOnly ? 'Read-Only' : ($vetClinic->isTrial() ? 'Trial ' . $vetClinic->daysRemaining() . 'h' : 'Premium') }}
                        </span>
                    </div>
                    <div class="text-[11px] text-slate-700 font-medium">
                        Peran: <span class="font-bold">{{ $vetMembership->role_label }}</span>
                    </div>

                    @if(isset($vetMemberships) && $vetMemberships->count() > 1)
                        <form method="POST" action="{{ route('vetmu.switch-clinic', $vetClinic->id) }}" x-data>
                            @csrf
                            <label class="sr-only" for="switch_clinic_select">Pilih Klinik</label>
                            <select id="switch_clinic_select"
                                @change="if($event.target.value) { $el.action = '/vetmu/app/switch-clinic/' + $event.target.value; $el.submit(); }"
                                class="w-full text-xs rounded-lg border-slate-300 bg-white py-1.5 px-2 text-slate-800">
                                @foreach($vetMemberships as $m)
                                    <option value="{{ $m->clinic_id }}" {{ (int) $m->clinic_id === (int) $vetClinic->id ? 'selected' : '' }}>
                                        {{ $m->clinic->name }} ({{ $m->role_label }})
                                    </option>
                                @endforeach
                            </select>
                        </form>
                    @endif
                </div>

                <nav class="flex-1 px-3 py-2 space-y-5" aria-label="Menu Utama Klinik">
                    <div class="space-y-1">
                        <div class="px-3 pb-1 text-[11px] font-bold uppercase tracking-wider text-slate-600">Operasional</div>

                        <a href="{{ route('vetmu.dashboard') }}" @click="mobileSidebarOpen = false"
                            class="flex items-center gap-3 px-3.5 py-2.5 min-h-[44px] rounded-xl text-xs font-semibold transition focus-visible:ring-2 focus-visible:ring-teal-700 {{ request()->routeIs('vetmu.dashboard') ? 'bg-teal-700 text-white font-bold' : 'text-slate-700 hover:bg-slate-100' }}">
                            <span>Ringkasan Klinik</span>
                        </a>

                        <a href="{{ route('vetmu.patients.index') }}" @click="mobileSidebarOpen = false"
                            class="flex items-center gap-3 px-3.5 py-2.5 min-h-[44px] rounded-xl text-xs font-semibold transition focus-visible:ring-2 focus-visible:ring-teal-700 {{ request()->routeIs('vetmu.patients.*') ? 'bg-teal-700 text-white font-bold' : 'text-slate-700 hover:bg-slate-100' }}">
                            <span>Pasien Walk-In & Pemilik</span>
                        </a>

                        @if($canSoap)
                            <a href="{{ route('vetmu.medical-records.index') }}" @click="mobileSidebarOpen = false"
                                class="flex items-center gap-3 px-3.5 py-2.5 min-h-[44px] rounded-xl text-xs font-semibold transition focus-visible:ring-2 focus-visible:ring-teal-700 {{ request()->routeIs('vetmu.medical-records.*') ? 'bg-teal-700 text-white font-bold' : 'text-slate-700 hover:bg-slate-100' }}">
                                <span>Rekam Medis (SOAP)</span>
                            </a>
                        @endif

                        @if($canPharmacy)
                            <a href="{{ route('vetmu.farmasi.prescriptions.index') }}" @click="mobileSidebarOpen = false"
                                class="flex items-center gap-3 px-3.5 py-2.5 min-h-[44px] rounded-xl text-xs font-semibold transition focus-visible:ring-2 focus-visible:ring-teal-700 {{ request()->routeIs('vetmu.farmasi.*') ? 'bg-teal-700 text-white font-bold' : 'text-slate-700 hover:bg-slate-100' }}">
                                <span>Antrean Resep Farmasi</span>
                            </a>
                        @endif
                    </div>

                    @if($isOwner)
                        <div class="space-y-1">
                            <div class="px-3 pb-1 text-[11px] font-bold uppercase tracking-wider text-slate-600">Manajemen Owner</div>

                            @if($vetClinic->hasFeature('allow_billing_invoice'))
                                <a href="{{ route('vetmu.billing.index') }}" @click="mobileSidebarOpen = false"
                                    class="flex items-center gap-3 px-3.5 py-2.5 min-h-[44px] rounded-xl text-xs font-semibold transition focus-visible:ring-2 focus-visible:ring-teal-700 {{ request()->routeIs('vetmu.billing.*') ? 'bg-teal-700 text-white font-bold' : 'text-slate-700 hover:bg-slate-100' }}">
                                    <span>Kasir & Tagihan</span>
                                </a>
                            @endif

                            @if($vetClinic->hasFeature('allow_service_pricing'))
                                <a href="{{ route('vetmu.services.index') }}" @click="mobileSidebarOpen = false"
                                    class="flex items-center gap-3 px-3.5 py-2.5 min-h-[44px] rounded-xl text-xs font-semibold transition focus-visible:ring-2 focus-visible:ring-teal-700 {{ request()->routeIs('vetmu.services.*') ? 'bg-teal-700 text-white font-bold' : 'text-slate-700 hover:bg-slate-100' }}">
                                    <span>Tarif Layanan & Tindakan</span>
                                </a>
                            @endif

                            @if($vetClinic->hasFeature('allow_medicine_inventory'))
                                <a href="{{ route('vetmu.medicines.index') }}" @click="mobileSidebarOpen = false"
                                    class="flex items-center gap-3 px-3.5 py-2.5 min-h-[44px] rounded-xl text-xs font-semibold transition focus-visible:ring-2 focus-visible:ring-teal-700 {{ request()->routeIs('vetmu.medicines.*') ? 'bg-teal-700 text-white font-bold' : 'text-slate-700 hover:bg-slate-100' }}">
                                    <span>Master Obat & Harga Resep</span>
                                </a>
                            @endif

                            @if($vetClinic->hasFeature('allow_team_management'))
                                <a href="{{ route('vetmu.team.index') }}" @click="mobileSidebarOpen = false"
                                    class="flex items-center gap-3 px-3.5 py-2.5 min-h-[44px] rounded-xl text-xs font-semibold transition focus-visible:ring-2 focus-visible:ring-teal-700 {{ request()->routeIs('vetmu.team.*') ? 'bg-teal-700 text-white font-bold' : 'text-slate-700 hover:bg-slate-100' }}">
                                    <span>Tim Dokter & Farmasi</span>
                                </a>
                            @endif

                            @if($vetClinic->hasFeature('allow_financial_reports'))
                                <a href="{{ route('vetmu.reports.index') }}" @click="mobileSidebarOpen = false"
                                    class="flex items-center gap-3 px-3.5 py-2.5 min-h-[44px] rounded-xl text-xs font-semibold transition focus-visible:ring-2 focus-visible:ring-teal-700 {{ request()->routeIs('vetmu.reports.*') ? 'bg-teal-700 text-white font-bold' : 'text-slate-700 hover:bg-slate-100' }}">
                                    <span>Laporan Omzet Klinik</span>
                                </a>
                            @endif

                            <a href="{{ route('vetmu.subscription.index') }}" @click="mobileSidebarOpen = false"
                                class="flex items-center gap-3 px-3.5 py-2.5 min-h-[44px] rounded-xl text-xs font-semibold transition focus-visible:ring-2 focus-visible:ring-teal-700 {{ request()->routeIs('vetmu.subscription.*') ? 'bg-teal-700 text-white font-bold' : 'text-slate-700 hover:bg-slate-100' }}">
                                <span>Langganan & Paket</span>
                            </a>

                            <a href="{{ route('vetmu.settings') }}" @click="mobileSidebarOpen = false"
                                class="flex items-center gap-3 px-3.5 py-2.5 min-h-[44px] rounded-xl text-xs font-semibold transition focus-visible:ring-2 focus-visible:ring-teal-700 {{ request()->routeIs('vetmu.settings') ? 'bg-teal-700 text-white font-bold' : 'text-slate-700 hover:bg-slate-100' }}">
                                <span>Profil & Kop Klinik</span>
                            </a>
                        </div>
                    @endif

                    <div class="space-y-1 pt-2 border-t border-slate-100">
                        <a href="{{ route('dashboard') }}" class="flex items-center gap-2 px-3.5 py-2.5 min-h-[44px] rounded-xl text-xs font-semibold text-slate-700 hover:bg-slate-100">
                            <span>Kembali ke KucingMu</span>
                        </a>
                    </div>
                </nav>
            </div>

            <div class="p-3 border-t border-slate-200 bg-slate-50 shrink-0">
                <div class="p-2.5 rounded-xl bg-white border border-slate-200 flex items-center justify-between gap-2">
                    <div class="min-w-0">
                        <div class="text-xs font-bold text-slate-900 truncate">{{ $authUser->name }}</div>
                        <div class="text-[11px] text-slate-600 truncate">{{ $authUser->email }}</div>
                    </div>
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" class="min-h-[44px] min-w-[44px] flex items-center justify-center rounded-lg text-slate-600 hover:text-rose-700 hover:bg-rose-50 focus-visible:ring-2 focus-visible:ring-teal-700" title="Keluar" aria-label="Keluar dari akun">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1" />
                            </svg>
                        </button>
                    </form>
                </div>
            </div>
        </aside>

        <!-- Main Workspace -->
        <div class="flex-1 flex flex-col min-w-0 min-h-screen">
            <header class="bg-white border-b border-slate-200 sticky top-0 z-30 h-16 shrink-0 flex items-center px-4 sm:px-6 justify-between gap-4">
                <div class="flex items-center gap-3 min-w-0">
                    <button @click="toggleSidebar()" type="button"
                        class="min-h-[44px] min-w-[44px] flex items-center justify-center rounded-xl text-slate-700 hover:bg-slate-100 focus-visible:ring-2 focus-visible:ring-teal-700"
                        aria-label="Buka atau tutup menu samping">
                        <svg class="h-6 w-6" stroke="currentColor" fill="none" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16" />
                        </svg>
                    </button>
                    <div class="min-w-0">
                        <div class="text-sm font-bold text-slate-900 truncate">{{ $vetClinic->name }}</div>
                        <div class="text-xs text-slate-600 truncate">{{ $vetClinic->clinic_code }} &bull; {{ $vetClinic->plan?->name ?? 'Paket VetMu' }}</div>
                    </div>
                </div>

                <div class="flex items-center gap-2.5 shrink-0">
                    @if($vetMembership->canEditSoap() && !$isReadOnly)
                        <a href="{{ route('vetmu.medical-records.create') }}"
                            class="button-primary min-h-[44px] text-xs px-4 py-2">
                            + Periksa Pasien
                        </a>
                    @endif
                </div>
            </header>

            @if($isReadOnly)
                <div class="bg-amber-50 border-b border-amber-300 px-4 sm:px-6 py-3 text-xs text-amber-950 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                    <div>
                        <strong>Mode Read-Only:</strong> Masa aktif paket {{ $vetClinic->plan?->name ?? 'langganan' }} telah berakhir. Anda tetap dapat melihat dan mencetak arsip rekam medis atau kwitansi lama.
                    </div>
                    @if($isOwner)
                        <a href="{{ route('vetmu.subscription.index') }}" class="inline-flex items-center justify-center min-h-[40px] px-3.5 py-1.5 rounded-lg bg-amber-800 hover:bg-amber-900 text-white font-bold shrink-0">
                            Perpanjang Sekarang
                        </a>
                    @endif
                </div>
            @endif

            <main id="vetmu-main" tabindex="-1" class="flex-1 focus:outline-none">
                @if(session('success'))
                    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 pt-5">
                        <div class="p-4 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-950 text-sm font-medium">
                            {{ session('success') }}
                        </div>
                    </div>
                @endif
                @if(session('error'))
                    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 pt-5">
                        <div class="p-4 rounded-xl bg-rose-50 border border-rose-200 text-rose-950 text-sm font-medium">
                            {{ session('error') }}
                        </div>
                    </div>
                @endif
                @if(session('info'))
                    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 pt-5">
                        <div class="p-4 rounded-xl bg-sky-50 border border-sky-200 text-sky-950 text-sm font-medium">
                            {{ session('info') }}
                        </div>
                    </div>
                @endif

                {{ $slot }}
            </main>

            <footer class="mt-auto py-4 border-t border-slate-200 bg-white text-xs text-slate-600 px-4 sm:px-6">
                <div class="max-w-7xl mx-auto flex flex-col sm:flex-row items-center justify-between gap-2">
                    <span>VetMu by KucingMu. Sistem Rekam Medis & Operasional Klinik Hewan.</span>
                    <a href="{{ route('privacy.policy') }}" class="underline hover:text-teal-800">Kebijakan Privasi</a>
                </div>
            </footer>
        </div>
    </div>
</body>

</html>
