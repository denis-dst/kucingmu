@php
    $prefix = $prefix ?? '';
    $fieldName = fn (string $key): string => $prefix !== '' ? "{$prefix}[{$key}]" : $key;
@endphp

<div class="space-y-6">
    <div class="p-5 rounded-2xl bg-slate-50 border border-slate-200 space-y-4">
        <h3 class="font-outfit text-base font-bold text-slate-900">1. Rekening Transfer Bank Manual (Langganan Klinik)</h3>
        <div class="grid sm:grid-cols-2 gap-4">
            <div>
                <label class="form-label">Nama Bank *</label>
                <input type="text" name="{{ $fieldName('vetmu_manual_bank_name') }}" value="{{ $keys['vetmu_manual_bank_name'] }}" required class="form-input text-sm bg-white">
            </div>
            <div>
                <label class="form-label">Nomor Rekening</label>
                <input type="text" name="{{ $fieldName('vetmu_manual_account_number') }}" value="{{ $keys['vetmu_manual_account_number'] }}" class="form-input text-sm bg-white">
            </div>
        </div>
        <div>
            <label class="form-label">Atas Nama Rekening *</label>
            <input type="text" name="{{ $fieldName('vetmu_manual_account_holder') }}" value="{{ $keys['vetmu_manual_account_holder'] }}" required class="form-input text-sm bg-white">
        </div>
        <div>
            <label class="form-label">Catatan / Instruksi Transfer</label>
            <textarea name="{{ $fieldName('vetmu_manual_qris_note') }}" rows="2" class="form-input text-sm bg-white">{{ $keys['vetmu_manual_qris_note'] }}</textarea>
        </div>
    </div>

    <div class="p-5 rounded-2xl bg-slate-50 border border-slate-200 space-y-4">
        <div>
            <h3 class="font-outfit text-base font-bold text-slate-900">2. Modul Payment Gateway (Xendit)</h3>
            <p class="text-xs text-slate-600 mt-0.5">Aktifkan opsi di bawah dan masukkan API Key Xendit ketika pembayaran otomatis siap digunakan.</p>
        </div>

        <label class="flex items-center gap-2 text-sm font-semibold text-slate-800 cursor-pointer">
            @if($prefix !== '')
                <input type="hidden" name="{{ $fieldName('vetmu_xendit_enabled') }}" value="0">
            @endif
            <input type="checkbox" name="{{ $fieldName('vetmu_xendit_enabled') }}" value="1" {{ $keys['vetmu_xendit_enabled'] === '1' ? 'checked' : '' }} class="rounded text-teal-700">
            <span>Aktifkan Pembayaran Otomatis Xendit</span>
        </label>

        <div class="grid sm:grid-cols-2 gap-4">
            <div>
                <label class="form-label">Mode Environment</label>
                <select name="{{ $fieldName('vetmu_xendit_mode') }}" class="form-input text-sm bg-white">
                    <option value="sandbox" {{ $keys['vetmu_xendit_mode'] === 'sandbox' ? 'selected' : '' }}>Sandbox (Testing)</option>
                    <option value="production" {{ $keys['vetmu_xendit_mode'] === 'production' ? 'selected' : '' }}>Production (Live)</option>
                </select>
            </div>
            <div>
                <label class="form-label">Webhook Callback URL</label>
                <input type="text" readonly value="{{ route('vetmu.webhook.xendit') }}" class="form-input text-xs font-mono bg-white">
            </div>
        </div>

        <div>
            <label class="form-label">Xendit Secret API Key</label>
            <input type="password" name="{{ $fieldName('vetmu_xendit_secret_key') }}" value="{{ $keys['vetmu_xendit_secret_key'] }}" placeholder="xnd_development_..." class="form-input text-xs font-mono bg-white">
        </div>

        <div>
            <label class="form-label">Xendit Webhook Verification Token</label>
            <input type="password" name="{{ $fieldName('vetmu_xendit_callback_token') }}" value="{{ $keys['vetmu_xendit_callback_token'] }}" class="form-input text-xs font-mono bg-white">
        </div>
    </div>
</div>
