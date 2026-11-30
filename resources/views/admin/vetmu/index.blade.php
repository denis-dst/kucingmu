<x-app-layout>
    <div class="py-8 max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
        <div class="bg-white rounded-2xl border border-slate-200 p-6 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <div>
                <div class="text-xs font-bold uppercase tracking-wider text-teal-800">Superadmin VetMu SaaS</div>
                <h1 class="font-outfit text-2xl font-bold text-slate-900 mt-1">Klinik Terdaftar & Status Langganan</h1>
                <p class="text-xs sm:text-sm text-slate-600 mt-1">Pantau seluruh klinik hewan dan praktik mandiri VetMu, atur paket, perpanjang masa aktif, atau tangguhkan klinik.</p>
            </div>
            <div class="flex flex-wrap gap-2">
                <a href="{{ route('admin.vetmu.plans') }}" class="button-secondary text-xs min-h-[40px]">Kelola Paket</a>
                <a href="{{ route('admin.vetmu.payments') }}" class="button-secondary text-xs min-h-[40px]">Verifikasi Bayar ({{ $stats['pending_payments'] }})</a>
                <a href="{{ route('admin.vetmu.settings') }}" class="button-primary text-xs min-h-[40px]">Rekening & Xendit</a>
            </div>
        </div>

        @if(session('success'))
            <div class="p-4 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-950 text-xs sm:text-sm font-medium">{{ session('success') }}</div>
        @endif

        <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
            <div class="bg-white p-5 rounded-2xl border border-slate-200">
                <div class="text-xs font-semibold text-slate-600">Total Klinik</div>
                <div class="font-outfit text-2xl font-bold text-slate-900 mt-1">{{ $stats['total_clinics'] }}</div>
            </div>
            <div class="bg-white p-5 rounded-2xl border border-slate-200">
                <div class="text-xs font-semibold text-slate-600">Free Trial Aktif</div>
                <div class="font-outfit text-2xl font-bold text-amber-700 mt-1">{{ $stats['trial_clinics'] }}</div>
            </div>
            <div class="bg-white p-5 rounded-2xl border border-slate-200">
                <div class="text-xs font-semibold text-slate-600">Premium Aktif</div>
                <div class="font-outfit text-2xl font-bold text-teal-800 mt-1">{{ $stats['active_premium'] }}</div>
            </div>
            <div class="bg-white p-5 rounded-2xl border border-slate-200">
                <div class="text-xs font-semibold text-slate-600">Menunggu Verifikasi Bayar</div>
                <div class="font-outfit text-2xl font-bold text-rose-700 mt-1">{{ $stats['pending_payments'] }}</div>
            </div>
        </div>

        <div class="bg-white rounded-2xl border border-slate-200 p-5 space-y-4">
            <form method="GET" action="{{ route('admin.vetmu.index') }}" class="flex flex-col sm:flex-row gap-3">
                <input type="text" name="search" value="{{ $search }}" placeholder="Cari nama klinik, kode klinik, kota, atau owner..." class="form-input text-xs flex-1">
                <select name="status" class="form-input text-xs sm:w-48">
                    <option value="all" {{ $status === 'all' ? 'selected' : '' }}>Semua Status</option>
                    <option value="trial" {{ $status === 'trial' ? 'selected' : '' }}>Free Trial</option>
                    <option value="active" {{ $status === 'active' ? 'selected' : '' }}>Premium Aktif</option>
                    <option value="expired" {{ $status === 'expired' ? 'selected' : '' }}>Expired (Read-Only)</option>
                    <option value="suspended" {{ $status === 'suspended' ? 'selected' : '' }}>Dinonaktifkan</option>
                </select>
                <button type="submit" class="button-primary text-xs min-h-[40px]">Filter</button>
            </form>

            @if($clinics->isEmpty())
                <div class="py-12 text-center text-sm text-slate-600">Belum ada klinik VetMu terdaftar sesuai filter.</div>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs border-collapse">
                        <thead>
                            <tr class="border-b border-slate-200 text-slate-600 bg-slate-50">
                                <th class="py-3 px-3 font-bold">Klinik</th>
                                <th class="py-3 px-3 font-bold">Owner</th>
                                <th class="py-3 px-3 font-bold">Paket & Masa Aktif</th>
                                <th class="py-3 px-3 font-bold">Statistik</th>
                                <th class="py-3 px-3 font-bold">Kelola Langganan</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200">
                            @foreach($clinics as $c)
                                <tr>
                                    <td class="py-3 px-3 align-top">
                                        <div class="font-bold text-slate-900">{{ $c->name }}</div>
                                        <div class="text-slate-600 font-mono text-[11px]">{{ $c->clinic_code }} &bull; {{ $c->clinic_type_label }}</div>
                                        <div class="text-slate-600">{{ $c->city }}</div>
                                    </td>
                                    <td class="py-3 px-3 align-top">
                                        <div class="font-semibold text-slate-900">{{ $c->owner?->name ?? '-' }}</div>
                                        <div class="text-slate-600">{{ $c->owner?->email }}</div>
                                        <div class="text-slate-600">{{ $c->phone }}</div>
                                    </td>
                                    <td class="py-3 px-3 align-top space-y-1">
                                        <div class="font-bold text-teal-800">{{ $c->plan?->name ?? '-' }}</div>
                                        <div>
                                            <span class="px-2 py-0.5 rounded text-[11px] font-bold {{ $c->isReadOnly() ? 'bg-rose-100 text-rose-800' : ($c->isTrial() ? 'bg-amber-100 text-amber-900' : 'bg-emerald-100 text-emerald-900') }}">
                                                {{ $c->status_label }}
                                            </span>
                                        </div>
                                        <div class="text-slate-600">
                                            Berakhir: {{ $c->activeExpirationDate()?->format('d M Y H:i') ?? '-' }}
                                        </div>
                                    </td>
                                    <td class="py-3 px-3 align-top text-slate-700 space-y-0.5">
                                        <div>Staf: <strong>{{ $c->clinic_users_count }}</strong></div>
                                        <div>Pasien: <strong>{{ $c->patients_count }}</strong></div>
                                        <div>SOAP: <strong>{{ $c->medical_records_count }}</strong></div>
                                        <div>Invoice: <strong>{{ $c->invoices_count }}</strong></div>
                                    </td>
                                    <td class="py-3 px-3 align-top">
                                        <form method="POST" action="{{ route('admin.vetmu.clinics.subscription', $c) }}" class="space-y-2 min-w-[240px]">
                                            @csrf
                                            @method('PUT')
                                            <select name="plan_id" class="w-full text-xs rounded-lg border-slate-300 py-1.5">
                                                @foreach($plans as $p)
                                                    <option value="{{ $p->id }}" {{ (int) $c->plan_id === (int) $p->id ? 'selected' : '' }}>{{ $p->name }}</option>
                                                @endforeach
                                            </select>
                                            <div class="grid grid-cols-2 gap-1.5">
                                                <select name="subscription_status" class="text-xs rounded-lg border-slate-300 py-1.5">
                                                    <option value="trial" {{ $c->subscription_status === 'trial' ? 'selected' : '' }}>Trial</option>
                                                    <option value="active" {{ $c->subscription_status === 'active' ? 'selected' : '' }}>Active</option>
                                                    <option value="expired" {{ $c->subscription_status === 'expired' ? 'selected' : '' }}>Expired</option>
                                                    <option value="suspended" {{ $c->subscription_status === 'suspended' ? 'selected' : '' }}>Suspended</option>
                                                </select>
                                                <input type="number" name="extend_days" min="0" placeholder="+Hari" class="text-xs rounded-lg border-slate-300 py-1.5 px-2">
                                            </div>
                                            <label class="flex items-center gap-1.5 text-[11px] text-slate-700">
                                                <input type="checkbox" name="is_active" value="1" {{ $c->is_active ? 'checked' : '' }} class="rounded text-teal-700">
                                                <span>Klinik Aktif</span>
                                            </label>
                                            <button type="submit" class="btn-action-primary w-full py-1.5">Simpan Perubahan</button>
                                        </form>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="pt-3">{{ $clinics->links() }}</div>
            @endif
        </div>
    </div>
</x-app-layout>
