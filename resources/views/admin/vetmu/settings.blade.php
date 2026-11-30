<x-app-layout>
    <div class="py-8 max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
        <div class="bg-white rounded-2xl border border-slate-200 p-6 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <div>
                <div class="text-xs font-bold uppercase tracking-wider text-teal-800">Pengaturan Pembayaran SaaS</div>
                <h1 class="font-outfit text-2xl font-bold text-slate-900 mt-1">Rekening Manual & Modul Xendit VetMu</h1>
            </div>
            <a href="{{ route('admin.vetmu.index') }}" class="button-secondary text-xs min-h-[40px]">Kembali ke Klinik</a>
        </div>

        @if(session('success'))
            <div class="p-4 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-950 text-xs sm:text-sm font-medium">{{ session('success') }}</div>
        @endif

        <form method="POST" action="{{ route('admin.vetmu.settings.update') }}" class="space-y-6">
            @csrf
            @method('PUT')

            <div class="bg-white rounded-2xl border border-slate-200 p-6 space-y-4">
                <h2 class="font-outfit text-lg font-bold text-slate-900">1. Rekening Transfer Bank Manual</h2>
                <div class="grid sm:grid-cols-2 gap-4">
                    <div>
                        <label class="form-label">Nama Bank *</label>
                        <input type="text" name="vetmu_manual_bank_name" value="{{ $keys['vetmu_manual_bank_name'] }}" required class="form-input text-sm">
                    </div>
                    <div>
                        <label class="form-label">Nomor Rekening</label>
                        <input type="text" name="vetmu_manual_account_number" value="{{ $keys['vetmu_manual_account_number'] }}" class="form-input text-sm">
                    </div>
                </div>
                <div>
                    <label class="form-label">Atas Nama Rekening *</label>
                    <input type="text" name="vetmu_manual_account_holder" value="{{ $keys['vetmu_manual_account_holder'] }}" required class="form-input text-sm">
                </div>
                <div>
                    <label class="form-label">Catatan / Instruksi Transfer</label>
                    <textarea name="vetmu_manual_qris_note" rows="2" class="form-input text-sm">{{ $keys['vetmu_manual_qris_note'] }}</textarea>
                </div>
            </div>

            <div class="bg-white rounded-2xl border border-slate-200 p-6 space-y-4">
                <div class="flex items-start justify-between gap-4">
                    <div>
                        <h2 class="font-outfit text-lg font-bold text-slate-900">2. Modul Payment Gateway (Xendit)</h2>
                        <p class="text-xs text-slate-600 mt-0.5">Modul sudah siap dihubungkan. Aktifkan centang di bawah dan masukkan Secret Key Xendit ketika akun Xendit siap digunakan.</p>
                    </div>
                </div>

                <label class="flex items-center gap-2 text-sm font-semibold text-slate-800 cursor-pointer">
                    <input type="checkbox" name="vetmu_xendit_enabled" value="1" {{ $keys['vetmu_xendit_enabled'] === '1' ? 'checked' : '' }} class="rounded text-teal-700">
                    <span>Aktifkan Pembayaran Otomatis Xendit</span>
                </label>

                <div class="grid sm:grid-cols-2 gap-4">
                    <div>
                        <label class="form-label">Mode Environment</label>
                        <select name="vetmu_xendit_mode" class="form-input text-sm">
                            <option value="sandbox" {{ $keys['vetmu_xendit_mode'] === 'sandbox' ? 'selected' : '' }}>Sandbox (Testing)</option>
                            <option value="production" {{ $keys['vetmu_xendit_mode'] === 'production' ? 'selected' : '' }}>Production (Live)</option>
                        </select>
                    </div>
                    <div>
                        <label class="form-label">Webhook Callback URL</label>
                        <input type="text" readonly value="{{ route('vetmu.webhook.xendit') }}" class="form-input text-xs font-mono bg-slate-50">
                    </div>
                </div>

                <div>
                    <label class="form-label">Xendit Secret API Key</label>
                    <input type="password" name="vetmu_xendit_secret_key" value="{{ $keys['vetmu_xendit_secret_key'] }}" placeholder="xnd_development_..." class="form-input text-xs font-mono">
                </div>

                <div>
                    <label class="form-label">Xendit Webhook Verification Token</label>
                    <input type="password" name="vetmu_xendit_callback_token" value="{{ $keys['vetmu_xendit_callback_token'] }}" class="form-input text-xs font-mono">
                </div>
            </div>

            <div class="flex justify-end">
                <button type="submit" class="button-primary min-h-[44px] text-sm">Simpan Konfigurasi Pembayaran</button>
            </div>
        </form>
    </div>
</x-app-layout>
