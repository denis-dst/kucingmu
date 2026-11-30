<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Rekam Medis {{ $record->record_number }} - {{ $record->patient_name }}</title>
    <style>
        @page { size: A4; margin: 1.5cm; }
        body { font-family: Arial, Helvetica, sans-serif; color: #1e293b; font-size: 10.5pt; line-height: 1.45; margin: 0; padding: 0; background: #fff; }
        .no-print { padding: 10px 18px; background: #f1f5f9; border-bottom: 1px solid #cbd5e1; display: flex; justify-content: space-between; align-items: center; }
        .btn-print { background: #0f766e; color: #fff; border: none; padding: 8px 16px; border-radius: 6px; font-weight: bold; cursor: pointer; }
        .container { max-width: 820px; margin: 0 auto; padding: 20px; }
        .header { border-bottom: 2px solid #0f766e; padding-bottom: 12px; margin-bottom: 18px; display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; }
        .header h1 { margin: 0; font-size: 15pt; color: #0f766e; }
        .header p { margin: 2px 0 0; font-size: 9pt; color: #475569; }
        .section { margin-bottom: 14px; }
        .section-title { font-size: 9.5pt; font-weight: bold; text-transform: uppercase; color: #0f766e; border-bottom: 1px solid #cbd5e1; padding-bottom: 4px; margin-bottom: 8px; }
        table { width: 100%; border-collapse: collapse; font-size: 9.5pt; }
        th, td { padding: 5px 8px; text-align: left; vertical-align: top; border-bottom: 1px solid #e2e8f0; }
        th { background: #f8fafc; color: #334155; }
        .signature { margin-top: 36px; display: flex; justify-content: flex-end; }
        .sig-box { width: 220px; text-align: center; font-size: 9.5pt; }
        .sig-line { margin-top: 56px; border-bottom: 1px solid #0f172a; }
        .watermark-note { margin-top: 24px; font-size: 8pt; color: #64748b; text-align: center; border-top: 1px dashed #cbd5e1; padding-top: 8px; }
        @media print { .no-print { display: none; } .container { padding: 0; } }
    </style>
</head>

<body>
    <div class="no-print">
        <span>Lembar Rekam Medis <strong>{{ $clinic->name }}</strong>: <strong>{{ $record->patient_name }}</strong> ({{ $record->record_number }})</span>
        <button type="button" onclick="window.print()" class="btn-print">Cetak Dokumen</button>
    </div>

    <div class="container">
        <div class="header">
            <div style="display:flex; gap:14px; align-items:center;">
                @if($logoSrc = ($clinic->logo_data_uri ?: $clinic->logo_url))
                    <img src="{{ $logoSrc }}" alt="Logo {{ $clinic->name }}" style="height:56px; max-width:150px; width:auto; object-fit:contain;">
                @endif
                <div>
                    <h1 style="font-size:16pt; margin:0; color:#0f766e;">{{ $clinic->name }}</h1>
                    <p style="font-weight:bold; color:#334155; font-size:9pt; margin:2px 0;">{{ $clinic->clinic_type_label }}</p>
                    <p>{{ $clinic->address ?: $clinic->city }} @if($clinic->phone) &bull; Telp: {{ $clinic->phone }} @endif</p>
                    @if($clinic->sip_number)
                        <p>Izin Praktik / SIP: {{ $clinic->sip_number }}</p>
                    @endif
                </div>
            </div>
            <div style="text-align:right; font-size:9pt;">
                <div>No. Rekam Medis:</div>
                <strong style="font-size:11pt;">{{ $record->record_number }}</strong>
                <div>{{ $record->created_at->format('d F Y, H:i') }} WIB</div>
                <div>{{ $record->service_type_label }}</div>
            </div>
        </div>

        <div class="section">
            <div class="section-title">Identitas Pasien &amp; Pemilik</div>
            <table>
                <tr>
                    <td width="18%">Pasien</td>
                    <td width="32%"><strong>{{ $record->patient_name }}</strong> ({{ $record->patient_species_label }})</td>
                    <td width="18%">Pemilik</td>
                    <td width="32%"><strong>{{ $record->owner_name }}</strong></td>
                </tr>
                <tr>
                    <td>Ras / Kelamin</td>
                    <td>{{ $record->patient_breed }} / {{ $record->patient_gender_label }}</td>
                    <td>Telepon</td>
                    <td>{{ $record->owner_phone }}</td>
                </tr>
                <tr>
                    <td>Kode Pasien</td>
                    <td>{{ $record->patient_code ?: '-' }}</td>
                    <td>Dokter</td>
                    <td><strong>{{ $record->doctor?->name ?? '-' }}</strong></td>
                </tr>
            </table>
        </div>

        <div class="section">
            <div class="section-title">Catatan Klinis (SOAP)</div>
            <p><strong>S (Subjective):</strong> {{ $record->subjective?->member_complaint ?? $record->chief_complaint }}
                @if($record->subjective?->doctor_clarification) | Klarifikasi: {{ $record->subjective->doctor_clarification }} @endif
            </p>
            <p><strong>O (Objective):</strong> Berat {{ $record->weight }} kg &bull; Suhu {{ $record->temperature }} °C &bull; Kondisi: {{ $record->general_condition }}</p>
            <p><strong>A (Assessment):</strong> {{ $record->primaryDiagnosis?->diagnosis_name ?? $record->general_condition }}
                @if($record->primaryDiagnosis) ({{ ucfirst($record->primaryDiagnosis->certainty) }} - {{ ucfirst($record->primaryDiagnosis->severity) }}) @endif
            </p>
            <p><strong>P (Plan):</strong> {{ $record->treatment_notes ?: '-' }}
                @if($record->recommendation) <br>Instruksi Rumah: {{ $record->recommendation }} @endif
            </p>
        </div>

        @php $rx = $record->prescriptions->first(); @endphp
        @if($rx && ($rx->isManual() || $rx->items->isNotEmpty()))
            <div class="section">
                <div class="section-title">Resep Obat (#{{ $rx->prescription_number }})</div>
                @if($rx->isManual())
                    <p><strong>Resep Manual:</strong> Ditulis pada blanko kertas fisik. {{ $rx->notes }}</p>
                @else
                    <table>
                        <thead>
                            <tr>
                                <th>Nama Obat / Racikan</th>
                                <th>Sediaan / Rute</th>
                                <th>Dosis &amp; Frekuensi</th>
                                <th>Durasi &amp; Qty</th>
                                <th>Aturan Pakai</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($rx->items as $item)
                                <tr>
                                    <td>
                                        <strong>{{ $item->is_racikan ? ('Racikan: ' . ($item->racikan_name ?: $item->medicine_name_snapshot)) : $item->medicine_name_snapshot }}</strong>
                                        @if($item->is_racikan && $item->composition) <br><small>{{ $item->composition }}</small> @endif
                                    </td>
                                    <td>{{ ucfirst($item->dosage_form) }} / {{ ucfirst($item->administration_route) }}</td>
                                    <td>{{ $item->is_racikan ? $item->frequency_value : "{$item->dose_value} {$item->dose_unit} ({$item->frequency_value})" }}</td>
                                    <td>{{ $item->duration_value }} ({{ (int) round((float) $item->quantity_value) }} {{ $item->quantity_unit }})</td>
                                    <td>{{ $item->usage_instructions }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif
            </div>
        @endif

        <div class="signature">
            <div class="sig-box">
                <div>Dokter Hewan Pemeriksa,</div>
                <div class="sig-line"></div>
                <div style="font-weight:bold; margin-top:6px;">{{ $record->doctor?->name ?? '-' }}</div>
            </div>
        </div>

        @if(!$clinic->hasFeature('allow_custom_clinic_branding'))
            <div class="watermark-note">
                Dokumen Rekam Medis diterbitkan melalui VetMu by KucingMu (Paket Free Trial)
            </div>
        @elseif($clinic->letterhead_notes)
            <div class="watermark-note">{{ $clinic->letterhead_notes }}</div>
        @endif
    </div>
</body>

</html>
