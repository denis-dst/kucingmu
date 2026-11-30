<x-vetmu-layout>
    <div class="py-6 sm:py-8 max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
        <!-- Header Klinik -->
        <div class="bg-white rounded-2xl border border-slate-200 p-6 flex flex-col md:flex-row md:items-center justify-between gap-4">
            <div class="space-y-1">
                <div class="text-xs font-bold uppercase tracking-wider text-teal-800">
                    {{ $clinic->clinic_type_label }} &bull; {{ $clinic->clinic_code }}
                </div>
                <h1 class="font-outfit text-2xl sm:text-3xl font-bold text-slate-900">{{ $clinic->name }}</h1>
                <p class="text-xs sm:text-sm text-slate-600">
                    Paket aktif: <strong class="text-slate-900">{{ $clinic->plan?->name ?? '-' }}</strong>
                    ({{ $clinic->status_label }}@if(!$clinic->isReadOnly()), sisa {{ $clinic->daysRemaining() }} hari @endif)
                </p>
            </div>
            <div class="flex flex-wrap gap-2.5">
                @if(!$clinic->isReadOnly())
                    <a href="{{ route('vetmu.patients.create') }}" class="button-secondary min-h-[44px] text-xs px-4 py-2">+ Pasien Baru</a>
                    @if($membership->canEditSoap())
                        <a href="{{ route('vetmu.medical-records.create') }}" class="button-primary min-h-[44px] text-xs px-4 py-2">+ Mulai Pemeriksaan SOAP</a>
                    @endif
                @endif
            </div>
        </div>

        <!-- Ringkasan Operasional -->
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
            <div class="bg-white p-5 rounded-2xl border border-slate-200">
                <div class="text-xs font-semibold text-slate-600">Pasien Terdaftar</div>
                <div class="font-outfit text-2xl font-bold text-slate-900 mt-1">{{ $stats['patients_total'] }}</div>
                <div class="text-[11px] text-slate-600 mt-1">Semua spesies walk-in</div>
            </div>
            <div class="bg-white p-5 rounded-2xl border border-slate-200">
                <div class="text-xs font-semibold text-slate-600">SOAP Berjalan (Draft)</div>
                <div class="font-outfit text-2xl font-bold text-amber-700 mt-1">{{ $stats['in_progress'] }}</div>
                <div class="text-[11px] text-slate-600 mt-1">Pemeriksaan hari ini: {{ $stats['today_records'] }}</div>
            </div>
            <div class="bg-white p-5 rounded-2xl border border-slate-200">
                <div class="text-xs font-semibold text-slate-600">Antrean Farmasi</div>
                <div class="font-outfit text-2xl font-bold text-teal-800 mt-1">{{ $stats['pending_rx'] }}</div>
                <div class="text-[11px] text-slate-600 mt-1">Resep menunggu disiapkan</div>
            </div>
            @if($membership->isOwner())
                <div class="bg-white p-5 rounded-2xl border border-slate-200">
                    <div class="text-xs font-semibold text-slate-600">Omzet Lunas Hari Ini</div>
                    <div class="font-outfit text-2xl font-bold text-emerald-800 mt-1">Rp {{ number_format($stats['today_revenue'], 0, ',', '.') }}</div>
                    <div class="text-[11px] text-slate-600 mt-1">Tagihan belum lunas: {{ $stats['unpaid_invoices'] }}</div>
                </div>
            @else
                <div class="bg-white p-5 rounded-2xl border border-slate-200">
                    <div class="text-xs font-semibold text-slate-600">Peran Anda</div>
                    <div class="font-outfit text-xl font-bold text-slate-900 mt-1">{{ $membership->role_label }}</div>
                    <div class="text-[11px] text-slate-600 mt-1">Akses klinis terisolasi per klinik</div>
                </div>
            @endif
        </div>

        <div class="grid lg:grid-cols-12 gap-6">
            <!-- Draft SOAP & Kunjungan Terbaru -->
            <div class="lg:col-span-7 space-y-6">
                <div class="bg-white rounded-2xl border border-slate-200 p-5 space-y-4">
                    <div class="flex items-center justify-between gap-2">
                        <h2 class="font-outfit text-lg font-bold text-slate-900">Pemeriksaan SOAP Berjalan</h2>
                        <a href="{{ route('vetmu.medical-records.index') }}" class="text-xs font-bold text-teal-800 hover:underline">Lihat Semua</a>
                    </div>
                    @if($inProgressRecords->isEmpty())
                        <div class="p-6 text-center rounded-xl bg-slate-50 border border-slate-200 text-xs text-slate-600">
                            Tidak ada pemeriksaan SOAP berstatus draft saat ini.
                        </div>
                    @else
                        <div class="divide-y divide-slate-200">
                            @foreach($inProgressRecords as $rec)
                                <div class="py-3 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                                    <div class="min-w-0">
                                        <div class="flex items-center gap-2 flex-wrap">
                                            <span class="font-bold text-sm text-slate-900">{{ $rec->patient_name }}</span>
                                            <span class="px-2 py-0.5 rounded bg-slate-100 text-slate-700 text-[11px] font-semibold">{{ $rec->patient_species_label }}</span>
                                            <span class="font-mono text-[11px] text-slate-600">{{ $rec->record_number }}</span>
                                        </div>
                                        <div class="text-xs text-slate-600 mt-0.5 truncate">
                                            Pemilik: {{ $rec->owner_name }} &bull; Keluhan: {{ $rec->chief_complaint }}
                                        </div>
                                    </div>
                                    <a href="{{ route('vetmu.medical-records.examine', $rec) }}" class="btn-action-primary min-h-[38px] shrink-0">
                                        Lanjutkan SOAP
                                    </a>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>

                <div class="bg-white rounded-2xl border border-slate-200 p-5 space-y-4">
                    <div class="flex items-center justify-between gap-2">
                        <h2 class="font-outfit text-lg font-bold text-slate-900">Rekam Medis Terbaru</h2>
                        <a href="{{ route('vetmu.medical-records.index') }}" class="text-xs font-bold text-teal-800 hover:underline">Buka Arsip</a>
                    </div>
                    @if($recentRecords->isEmpty())
                        <div class="p-6 text-center rounded-xl bg-slate-50 border border-slate-200 text-xs text-slate-600">
                            Belum ada catatan rekam medis di klinik ini.
                        </div>
                    @else
                        <div class="divide-y divide-slate-200">
                            @foreach($recentRecords as $rec)
                                <div class="py-3 flex flex-col sm:flex-row sm:items-center justify-between gap-2 text-xs">
                                    <div class="min-w-0">
                                        <div class="font-bold text-slate-900">{{ $rec->patient_name }} ({{ $rec->patient_species_label }})</div>
                                        <div class="text-slate-600">
                                            {{ $rec->primaryDiagnosis?->diagnosis_name ?? $rec->status_label }} &bull; Dokter: {{ $rec->doctor?->name ?? '-' }}
                                        </div>
                                    </div>
                                    <div class="flex items-center gap-2 shrink-0">
                                        <span class="px-2 py-0.5 rounded text-[11px] font-bold {{ $rec->status_badge_class }}">{{ $rec->status_label }}</span>
                                        <a href="{{ route('vetmu.medical-records.show', $rec) }}" class="btn-action-secondary">Detail</a>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>
            </div>

            <!-- Panel Kanan: Kasir Owner atau Kuota Paket -->
            <div class="lg:col-span-5 space-y-6">
                @if($membership->isOwner() && $clinic->hasFeature('allow_billing_invoice'))
                    <div class="bg-white rounded-2xl border border-slate-200 p-5 space-y-4">
                        <div class="flex items-center justify-between">
                            <h2 class="font-outfit text-lg font-bold text-slate-900">Tagihan Menunggu Pelunasan</h2>
                            <a href="{{ route('vetmu.billing.index') }}" class="text-xs font-bold text-teal-800 hover:underline">Buka Kasir</a>
                        </div>
                        @if($unpaidInvoices->isEmpty())
                            <div class="p-5 text-center rounded-xl bg-slate-50 border border-slate-200 text-xs text-slate-600">
                                Semua tagihan kunjungan sudah lunas.
                            </div>
                        @else
                            <div class="divide-y divide-slate-200">
                                @foreach($unpaidInvoices as $inv)
                                    <div class="py-3 flex items-center justify-between gap-2 text-xs">
                                        <div class="min-w-0">
                                            <div class="font-bold text-slate-900 truncate">{{ $inv->patient?->name ?? 'Pasien' }} ({{ $inv->client?->name ?? '-' }})</div>
                                            <div class="font-mono text-[11px] text-slate-600">{{ $inv->invoice_number }}</div>
                                        </div>
                                        <div class="text-right shrink-0">
                                            <div class="font-bold text-slate-900">Rp {{ number_format((float) $inv->total_amount, 0, ',', '.') }}</div>
                                            <a href="{{ route('vetmu.billing.show', $inv) }}" class="text-teal-800 font-bold hover:underline">Proses Bayar</a>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        @endif
                    </div>
                @endif

                <div class="bg-white rounded-2xl border border-slate-200 p-5 space-y-3 text-xs">
                    <h2 class="font-outfit text-base font-bold text-slate-900">Kuota Paket {{ $clinic->plan?->name ?? '' }}</h2>
                    <div class="space-y-2 text-slate-700">
                        <div class="flex justify-between">
                            <span>Akun Dokter Aktif</span>
                            <strong>{{ $clinic->activeDoctorCount() }} / {{ $clinic->plan?->max_doctors ?? 'Bebas' }}</strong>
                        </div>
                        <div class="flex justify-between">
                            <span>Akun Farmasi Aktif</span>
                            <strong>{{ $clinic->activePharmacistCount() }} / {{ $clinic->plan?->max_pharmacists ?? 'Bebas' }}</strong>
                        </div>
                        <div class="flex justify-between">
                            <span>SOAP Bulan Ini</span>
                            <strong>{{ $clinic->monthlyMedicalRecordCount() }} / {{ $clinic->plan?->max_records_per_month ?? 'Bebas' }}</strong>
                        </div>
                    </div>
                    @if($membership->isOwner())
                        <div class="pt-2 border-t border-slate-100">
                            <a href="{{ route('vetmu.subscription.index') }}" class="button-secondary w-full text-center min-h-[40px] text-xs">
                                Kelola Langganan & Upgrade
                            </a>
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </div>
</x-vetmu-layout>
