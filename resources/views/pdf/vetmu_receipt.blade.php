<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="utf-8">
    <title>Kwitansi {{ $invoice->invoice_number }}</title>
    <style>
        body { font-family: DejaVu Sans, Arial, sans-serif; color: #1e293b; font-size: 10pt; line-height: 1.45; }
        .header { border-bottom: 2px solid #0f766e; padding-bottom: 10px; margin-bottom: 16px; }
        .title { font-size: 15pt; font-weight: bold; color: #0f766e; margin: 0; }
        .muted { color: #475569; font-size: 9pt; }
        table { width: 100%; border-collapse: collapse; margin-top: 12px; }
        th, td { padding: 6px 8px; border-bottom: 1px solid #e2e8f0; text-align: left; }
        th { background: #f8fafc; font-weight: bold; color: #334155; }
        .right { text-align: right; }
        .totals { width: 50%; margin-left: auto; margin-top: 16px; }
        .totals td { border-bottom: none; padding: 4px 8px; }
        .grand { font-size: 12pt; font-weight: bold; color: #0f766e; border-top: 1.5px solid #0f766e; padding-top: 6px; }
        .status-badge { display: inline-block; padding: 3px 8px; border-radius: 4px; font-weight: bold; font-size: 9pt; background: #ecfdf5; color: #065f46; }
    </style>
</head>

<body>
    <div class="header">
        <table style="margin-top:0; border:none; width:100%;">
            <tr>
                <td style="border:none; padding:0; vertical-align:top; text-align:left;">
                    <p class="title">{{ $clinic->name }}</p>
                    <div class="muted">{{ $clinic->address ?: $clinic->city }} @if($clinic->phone) | Telp: {{ $clinic->phone }} @endif</div>
                    @if($clinic->sip_number)
                        <div class="muted">SIP: {{ $clinic->sip_number }}</div>
                    @endif
                </td>
                @if($logoDataUri = $clinic->logo_data_uri)
                    <td style="border:none; padding:0; width:140px; vertical-align:top; text-align:right;">
                        <img src="{{ $logoDataUri }}" alt="Logo {{ $clinic->name }}" style="max-height:56px; max-width:130px;">
                    </td>
                @endif
            </tr>
        </table>
    </div>

    <table style="margin-top:0; border:none;">
        <tr>
            <td style="border:none; width:60%;">
                <strong>KWITANSI PEMBAYARAN KLINIK</strong><br>
                No. Invoice: <strong>{{ $invoice->invoice_number }}</strong><br>
                Pasien: {{ $invoice->patient?->name ?? '-' }} ({{ $invoice->patient?->species_label ?? '-' }})<br>
                Pemilik: {{ $invoice->client?->name ?? '-' }}
            </td>
            <td style="border:none; text-align:right; vertical-align:top;">
                <span class="status-badge">{{ strtoupper($invoice->status_label) }}</span><br>
                <span class="muted">Tanggal: {{ ($invoice->paid_at ?: $invoice->created_at)->format('d M Y, H:i') }} WIB</span><br>
                @if($invoice->payment_method)
                    <span class="muted">Metode: {{ $invoice->payment_method_label }}</span>
                @endif
            </td>
        </tr>
    </table>

    <table>
        <thead>
            <tr>
                <th>Jenis</th>
                <th>Uraian</th>
                <th class="right">Qty</th>
                <th class="right">Harga</th>
                <th class="right">Subtotal</th>
            </tr>
        </thead>
        <tbody>
            @foreach($invoice->items as $item)
                <tr>
                    <td>{{ $item->type_label }}</td>
                    <td>{{ $item->description }}</td>
                    <td class="right">{{ (int) round((float) $item->qty) }}</td>
                    <td class="right">Rp {{ number_format((float) $item->unit_price, 0, ',', '.') }}</td>
                    <td class="right">Rp {{ number_format((float) $item->subtotal, 0, ',', '.') }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <table class="totals">
        <tr>
            <td>Subtotal Layanan</td>
            <td class="right">Rp {{ number_format((float) $invoice->subtotal_services, 0, ',', '.') }}</td>
        </tr>
        <tr>
            <td>Subtotal Obat &amp; Racikan</td>
            <td class="right">Rp {{ number_format((float) ($invoice->subtotal_medicines + $invoice->compounding_fee), 0, ',', '.') }}</td>
        </tr>
        @if((float) $invoice->discount_amount > 0)
            <tr>
                <td>Diskon</td>
                <td class="right">- Rp {{ number_format((float) $invoice->discount_amount, 0, ',', '.') }}</td>
            </tr>
        @endif
        <tr>
            <td class="grand">Total Tagihan</td>
            <td class="right grand">Rp {{ number_format((float) $invoice->total_amount, 0, ',', '.') }}</td>
        </tr>
    </table>

    @if($invoice->notes)
        <p class="muted" style="margin-top:14px;">Catatan: {{ $invoice->notes }}</p>
    @endif

    <p class="muted" style="margin-top:24px; text-align:center;">
        {{ $clinic->letterhead_notes ?: 'Dokumen resmi diterbitkan melalui VetMu by KucingMu' }}
    </p>
</body>

</html>
