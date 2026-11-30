<x-vetmu-layout>
    <div class="py-6 sm:py-8 max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
        <div class="bg-white rounded-2xl border border-slate-200 p-6 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <div>
                <div class="text-xs font-bold uppercase tracking-wider text-teal-800">Buku Induk Pasien Klinik</div>
                <h1 class="font-outfit text-2xl font-bold text-slate-900 mt-1">Pasien Walk-In & Pemilik</h1>
                <p class="text-xs sm:text-sm text-slate-600 mt-1">Kelola pasien kucing, anjing, kelinci, burung, maupun hewan lainnya tanpa syarat keanggotaan KTAKuMu.</p>
            </div>
            @if(!$clinic->isReadOnly())
                <a href="{{ route('vetmu.patients.create') }}" class="button-primary min-h-[44px] text-xs px-4 py-2">+ Daftar Pasien Baru</a>
            @endif
        </div>

        <div class="bg-white rounded-2xl border border-slate-200 p-5 space-y-4">
            <form method="GET" action="{{ route('vetmu.patients.index') }}" class="flex flex-col sm:flex-row gap-3">
                <input type="text" name="search" value="{{ $search }}" placeholder="Cari nama hewan, kode pasien, ras, pemilik, atau no. HP..." class="form-input text-xs flex-1">
                <select name="species" class="form-input text-xs sm:w-48">
                    <option value="all" {{ $species === 'all' ? 'selected' : '' }}>Semua Spesies</option>
                    @foreach($speciesOptions as $sKey => $sLabel)
                        <option value="{{ $sKey }}" {{ $species === $sKey ? 'selected' : '' }}>{{ $sLabel }}</option>
                    @endforeach
                </select>
                <button type="submit" class="button-primary text-xs min-h-[42px]">Cari</button>
            </form>

            @if($patients->isEmpty())
                <div class="py-12 text-center space-y-3">
                    <div class="text-sm font-bold text-slate-800">Belum ada pasien ditemukan</div>
                    <p class="text-xs text-slate-600">Tambahkan pasien walk-in pertama untuk mulai mencatat rekam medis SOAP.</p>
                    @if(!$clinic->isReadOnly())
                        <a href="{{ route('vetmu.patients.create') }}" class="button-primary text-xs min-h-[40px]">+ Daftar Pasien Baru</a>
                    @endif
                </div>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs border-collapse">
                        <thead>
                            <tr class="border-b border-slate-200 bg-slate-50 text-slate-600">
                                <th class="py-3 px-3 font-bold">Pasien & Kode RM</th>
                                <th class="py-3 px-3 font-bold">Spesies & Ras</th>
                                <th class="py-3 px-3 font-bold">Pemilik (Walk-In)</th>
                                <th class="py-3 px-3 font-bold">Kunjungan</th>
                                <th class="py-3 px-3 font-bold text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200">
                            @foreach($patients as $p)
                                <tr>
                                    <td class="py-3 px-3 align-top">
                                        <div class="font-bold text-sm text-slate-900">{{ $p->name }}</div>
                                        <div class="font-mono text-[11px] text-slate-600">{{ $p->patient_code }}</div>
                                        @if($p->linked_cat_id && $p->linkedCat)
                                            <span class="inline-block mt-1 px-2 py-0.5 rounded bg-teal-50 border border-teal-200 text-teal-900 font-mono text-[10px] font-bold">
                                                KTAKuMu: {{ $p->linkedCat->unique_code }}
                                            </span>
                                        @endif
                                    </td>
                                    <td class="py-3 px-3 align-top text-slate-700">
                                        <div class="font-semibold">{{ $p->species_label }} &bull; {{ $p->gender_label }}</div>
                                        <div>{{ $p->breed ?: '-' }} @if($p->age_text !== '-') &bull; {{ $p->age_text }} @endif</div>
                                    </td>
                                    <td class="py-3 px-3 align-top text-slate-700">
                                        <div class="font-semibold text-slate-900">{{ $p->client?->name ?? '-' }}</div>
                                        <div>{{ $p->client?->phone ?? '-' }}</div>
                                    </td>
                                    <td class="py-3 px-3 align-top text-slate-700">
                                        <strong>{{ $p->medical_records_count }}</strong> SOAP
                                    </td>
                                    <td class="py-3 px-3 align-top text-right">
                                        <div class="inline-flex items-center gap-1.5">
                                            <a href="{{ route('vetmu.patients.show', $p) }}" class="btn-action-secondary">Profil</a>
                                            @if(!$clinic->isReadOnly() && $vetMembership->canEditSoap())
                                                <a href="{{ route('vetmu.medical-records.create', ['patient_id' => $p->id]) }}" class="btn-action-primary">+ SOAP</a>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="pt-3">{{ $patients->links() }}</div>
            @endif
        </div>
    </div>
</x-vetmu-layout>
