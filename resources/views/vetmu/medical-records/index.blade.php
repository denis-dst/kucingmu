<x-vetmu-layout>
    <div class="py-6 sm:py-8 max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
        <div class="bg-white rounded-2xl border border-slate-200 p-6 flex flex-col md:flex-row md:items-center justify-between gap-4">
            <div>
                <div class="text-xs font-bold uppercase tracking-wider text-teal-800">Rekam Medis Veteriner (SOAP)</div>
                <h1 class="font-outfit text-2xl font-bold text-slate-900 mt-1">Arsip & Pemeriksaan Pasien {{ $clinic->name }}</h1>
                <p class="text-xs sm:text-sm text-slate-600 mt-1">
                    Kelola pencatatan SOAP 5-langkah, resep elektronik/racikan, dan cetak lembar klinis.
                    @if($stats['monthly_limit'])
                        &bull; Kuota bulan ini: <strong>{{ $stats['monthly_used'] }} / {{ $stats['monthly_limit'] }}</strong>
                    @endif
                </p>
            </div>
            @if(!$clinic->isReadOnly() && $membership->canEditSoap())
                <a href="{{ route('vetmu.medical-records.create') }}" class="button-primary min-h-[44px] text-xs px-4 py-2 shrink-0">
                    + Mulai Pemeriksaan Baru
                </a>
            @endif
        </div>

        <div class="grid grid-cols-3 gap-4">
            <div class="bg-white p-4 sm:p-5 rounded-2xl border border-slate-200">
                <div class="text-xs font-semibold text-slate-600">Draft Berjalan</div>
                <div class="font-outfit text-2xl font-bold text-amber-700 mt-1">{{ $stats['in_progress'] }}</div>
            </div>
            <div class="bg-white p-4 sm:p-5 rounded-2xl border border-slate-200">
                <div class="text-xs font-semibold text-slate-600">Selesai (Completed)</div>
                <div class="font-outfit text-2xl font-bold text-emerald-800 mt-1">{{ $stats['completed'] }}</div>
            </div>
            <div class="bg-white p-4 sm:p-5 rounded-2xl border border-slate-200">
                <div class="text-xs font-semibold text-slate-600">Resep Menunggu Farmasi</div>
                <div class="font-outfit text-2xl font-bold text-teal-800 mt-1">{{ $stats['total_issued_rx'] }}</div>
            </div>
        </div>

        <div class="bg-white rounded-2xl border border-slate-200 p-5 space-y-4">
            <form method="GET" action="{{ route('vetmu.medical-records.index') }}" class="flex flex-col sm:flex-row gap-3">
                <input type="text" name="search" value="{{ request('search') }}" placeholder="Cari no. RM, nama hewan, ras, keluhan, atau pemilik..." class="form-input text-xs flex-1">
                <select name="status" class="form-input text-xs sm:w-44">
                    <option value="all">Semua Status</option>
                    <option value="in_progress" {{ request('status') === 'in_progress' ? 'selected' : '' }}>Sedang Diperiksa</option>
                    <option value="completed" {{ request('status') === 'completed' ? 'selected' : '' }}>Selesai</option>
                </select>
                <select name="service_type" class="form-input text-xs sm:w-44">
                    <option value="all">Semua Layanan</option>
                    <option value="clinic" {{ request('service_type') === 'clinic' ? 'selected' : '' }}>Klinik</option>
                    <option value="online" {{ request('service_type') === 'online' ? 'selected' : '' }}>Telekonsultasi</option>
                </select>
                <button type="submit" class="button-primary text-xs min-h-[42px]">Filter</button>
            </form>

            @if($records->isEmpty())
                <div class="py-12 text-center text-sm text-slate-600">
                    Belum ada rekam medis ditemukan.
                </div>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs border-collapse">
                        <thead>
                            <tr class="border-b border-slate-200 bg-slate-50 text-slate-600">
                                <th class="py-3 px-3 font-bold">No. RM & Waktu</th>
                                <th class="py-3 px-3 font-bold">Pasien & Pemilik</th>
                                <th class="py-3 px-3 font-bold">Keluhan / Diagnosis</th>
                                <th class="py-3 px-3 font-bold">Status</th>
                                <th class="py-3 px-3 font-bold text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200">
                            @foreach($records as $rec)
                                <tr>
                                    <td class="py-3 px-3 align-top">
                                        <div class="font-mono font-bold text-slate-900">{{ $rec->record_number }}</div>
                                        <div class="text-slate-600">{{ $rec->created_at->format('d M Y, H:i') }}</div>
                                    </td>
                                    <td class="py-3 px-3 align-top">
                                        <div class="font-bold text-slate-900">{{ $rec->patient_name }} ({{ $rec->patient_species_label }})</div>
                                        <div class="text-slate-600">Pemilik: {{ $rec->owner_name }}</div>
                                        <div class="text-slate-600">Dokter: {{ $rec->doctor?->name ?? '-' }}</div>
                                    </td>
                                    <td class="py-3 px-3 align-top text-slate-700">
                                        <div class="font-semibold text-slate-900">{{ $rec->primaryDiagnosis?->diagnosis_name ?? $rec->chief_complaint }}</div>
                                        @if($rec->primaryDiagnosis)
                                            <div class="text-slate-600 truncate max-w-xs">{{ $rec->chief_complaint }}</div>
                                        @endif
                                    </td>
                                    <td class="py-3 px-3 align-top">
                                        <span class="px-2 py-0.5 rounded text-[11px] font-bold {{ $rec->status_badge_class }}">{{ $rec->status_label }}</span>
                                    </td>
                                    <td class="py-3 px-3 align-top text-right">
                                        <div class="inline-flex items-center gap-1.5 flex-wrap justify-end">
                                            <a href="{{ route('vetmu.medical-records.show', $rec) }}" class="btn-action-secondary">Lihat</a>
                                            <a href="{{ route('vetmu.medical-records.print', $rec) }}" target="_blank" class="btn-action-secondary">Cetak</a>
                                            @if(!$rec->isCompleted() && !$clinic->isReadOnly() && $membership->canEditSoap())
                                                <a href="{{ route('vetmu.medical-records.examine', $rec) }}" class="btn-action-primary">SOAP</a>
                                            @endif
                                            @if($membership->isOwner() && $clinic->hasFeature('allow_billing_invoice') && $rec->vetInvoice)
                                                <a href="{{ route('vetmu.billing.show', $rec->vetInvoice) }}" class="btn-action-success">Kasir</a>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="pt-3">{{ $records->links() }}</div>
            @endif
        </div>
    </div>
</x-vetmu-layout>
