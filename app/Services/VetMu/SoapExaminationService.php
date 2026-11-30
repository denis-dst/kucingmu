<?php

namespace App\Services\VetMu;

use App\Models\MedicalRecord;
use App\Models\MedicalRecordAdvice;
use App\Models\MedicalRecordAuditLog;
use App\Models\MedicalRecordDiagnosis;
use App\Models\MedicalRecordFollowup;
use App\Models\MedicalRecordObjective;
use App\Models\MedicalRecordPlan;
use App\Models\MedicalRecordSubjective;
use App\Models\Medicine;
use App\Models\Prescription;
use App\Models\PrescriptionItem;
use App\Models\User;
use App\Models\VetMu\VetMedicine;
use App\Models\VetMu\VetService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SoapExaminationService
{
    public function __construct(
        protected ClinicBillingService $billingService
    ) {
    }

    public function saveSubjective(Request $request, MedicalRecord $record): void
    {
        $request->validate([
            'member_complaint' => 'required|string',
            'symptom_onset' => 'nullable|string|max:100',
            'symptom_history' => 'nullable|string',
            'appetite_history' => 'nullable|string|max:100',
            'drinking_history' => 'nullable|string|max:100',
            'urination_history' => 'nullable|string|max:100',
            'defecation_history' => 'nullable|string|max:100',
            'medication_history' => 'nullable|string',
            'allergy_history' => 'nullable|string',
            'vaccination_history' => 'nullable|string',
            'doctor_clarification' => 'nullable|string',
            'additional_notes' => 'nullable|string',
        ]);

        $record->update([
            'chief_complaint' => $request->member_complaint,
        ]);

        MedicalRecordSubjective::updateOrCreate(
            ['medical_record_id' => $record->id],
            [
                'member_complaint' => $request->member_complaint,
                'symptom_onset' => $request->symptom_onset,
                'symptom_history' => $request->symptom_history,
                'appetite_history' => $request->appetite_history,
                'drinking_history' => $request->drinking_history,
                'urination_history' => $request->urination_history,
                'defecation_history' => $request->defecation_history,
                'medication_history' => $request->medication_history,
                'allergy_history' => $request->allergy_history,
                'vaccination_history' => $request->vaccination_history,
                'doctor_clarification' => $request->doctor_clarification,
                'additional_notes' => $request->additional_notes,
            ]
        );
    }

    public function saveObjective(Request $request, MedicalRecord $record, float $maxWeight = 150.0): void
    {
        $request->validate([
            'weight' => "required|numeric|min:0.05|max:{$maxWeight}",
            'temperature' => 'required|numeric|min:30|max:45',
            'heart_rate' => 'nullable|numeric',
            'respiratory_rate' => 'nullable|numeric',
            'general_condition' => 'required|string|max:100',
            'body_condition_score' => 'nullable|string|max:20',
            'mucous_membrane' => 'nullable|string|max:50',
            'crt' => 'nullable|string|max:20',
            'systems' => 'nullable|array',
            'deworming_given' => 'nullable|boolean',
            'anti_flea_given' => 'nullable|boolean',
            'supplement_given' => 'nullable|boolean',
        ]);

        $record->update([
            'weight' => $request->weight,
            'temperature' => $request->temperature,
            'general_condition' => $request->general_condition,
            'deworming_given' => $request->boolean('deworming_given'),
            'anti_flea_given' => $request->boolean('anti_flea_given'),
            'supplement_given' => $request->boolean('supplement_given'),
        ]);

        $vitals = [
            'weight' => ['name' => 'Berat Badan', 'val' => $request->weight, 'unit' => 'kg'],
            'temperature' => ['name' => 'Suhu Tubuh', 'val' => $request->temperature, 'unit' => '°C'],
            'heart_rate' => ['name' => 'Denyut Jantung (HR)', 'val' => $request->heart_rate, 'unit' => 'bpm'],
            'respiratory_rate' => ['name' => 'Frekuensi Napas (RR)', 'val' => $request->respiratory_rate, 'unit' => 'rpm'],
            'bcs' => ['name' => 'Body Condition Score (BCS)', 'val' => null, 'unit' => 'skala 1-9', 'text' => $request->body_condition_score],
            'mucous_membrane' => ['name' => 'Selaput Lendir (Mukosa)', 'val' => null, 'unit' => null, 'text' => $request->mucous_membrane],
            'crt' => ['name' => 'Capillary Refill Time (CRT)', 'val' => null, 'unit' => 'detik', 'text' => $request->crt],
        ];

        foreach ($vitals as $code => $data) {
            MedicalRecordObjective::updateOrCreate(
                ['medical_record_id' => $record->id, 'parameter_code' => $code],
                [
                    'parameter_name' => $data['name'],
                    'value_numeric' => $data['val'] ?? null,
                    'value_text' => $data['text'] ?? null,
                    'unit' => $data['unit'] ?? null,
                    'examination_status' => ($data['val'] !== null || !empty($data['text'])) ? 'performed' : 'not_performed',
                    'finding' => 'normal',
                    'source_type' => 'doctor',
                    'observed_at' => now(),
                ]
            );
        }

        $systems = $request->input('systems', []);
        $systemLabels = [
            'eyes' => 'Mata (Ophthalmology)',
            'ears' => 'Telinga (Otic)',
            'oral_teeth' => 'Mulut & Gigi (Oral Cavity)',
            'skin_coat' => 'Kulit & Rambut (Dermatology)',
            'musculoskeletal' => 'Muskuloskeletal & Gerak',
            'thoracic_lung' => 'Dada & Paru-paru (Thorax)',
            'abdominal_digestive' => 'Abdomen & Pencernaan',
            'lymph_nodes' => 'Kelenjar Limfonodus',
            'urogenital' => 'Sistem Urogenital & Anus',
        ];

        foreach ($systemLabels as $code => $name) {
            $status = $systems[$code]['status'] ?? 'normal';
            $notes = $systems[$code]['notes'] ?? null;

            MedicalRecordObjective::updateOrCreate(
                ['medical_record_id' => $record->id, 'parameter_code' => "sys_{$code}"],
                [
                    'parameter_name' => $name,
                    'value_numeric' => null,
                    'value_text' => $status,
                    'unit' => null,
                    'examination_status' => 'performed',
                    'finding' => $status,
                    'source_type' => 'doctor',
                    'notes' => $notes,
                    'observed_at' => now(),
                ]
            );
        }
    }

    public function saveAssessment(Request $request, MedicalRecord $record): void
    {
        $request->validate([
            'primary_diagnosis' => 'required|string|max:255',
            'primary_certainty' => 'required|in:suspected,provisional,confirmed',
            'primary_severity' => 'required|in:mild,moderate,severe',
            'clinical_reasoning' => 'nullable|string',
            'secondary_diagnoses' => 'nullable|array',
        ]);

        $record->diagnoses()->delete();

        MedicalRecordDiagnosis::create([
            'medical_record_id' => $record->id,
            'diagnosis_name' => $request->primary_diagnosis,
            'diagnosis_type' => 'primary',
            'certainty' => $request->primary_certainty,
            'severity' => $request->primary_severity,
            'clinical_reasoning' => $request->clinical_reasoning,
            'is_primary' => true,
        ]);

        if ($request->filled('secondary_diagnoses')) {
            foreach ($request->secondary_diagnoses as $sec) {
                if (empty($sec['name'])) {
                    continue;
                }

                MedicalRecordDiagnosis::create([
                    'medical_record_id' => $record->id,
                    'diagnosis_name' => $sec['name'],
                    'diagnosis_type' => $sec['type'] ?? 'secondary',
                    'certainty' => $sec['certainty'] ?? 'provisional',
                    'severity' => $sec['severity'] ?? 'moderate',
                    'clinical_reasoning' => $sec['notes'] ?? null,
                    'is_primary' => false,
                ]);
            }
        }
    }

    public function savePlan(Request $request, MedicalRecord $record): void
    {
        $request->validate([
            'treatment_notes' => 'nullable|string',
            'home_care_instruction' => 'nullable|string',
            'warning_signs' => 'nullable|string',
            'followup_date' => 'nullable|date|after_or_equal:today',
            'followup_reason' => 'nullable|string',
            'internal_notes' => 'nullable|string',
            'service_ids' => 'nullable|array',
            'service_ids.*' => 'integer|exists:vet_services,id',
        ]);

        $record->update([
            'treatment_notes' => $request->treatment_notes,
            'recommendation' => $request->home_care_instruction,
            'internal_notes' => $request->internal_notes,
        ]);

        if (!empty($request->treatment_notes)) {
            MedicalRecordPlan::updateOrCreate(
                [
                    'medical_record_id' => $record->id,
                    'plan_type' => 'treatment',
                    'vet_service_id' => null,
                ],
                [
                    'description' => $request->treatment_notes,
                    'priority' => 'routine',
                    'status' => 'completed',
                ]
            );
        }

        // Sync selected clinic billable services when working inside VetMu
        if ($record->isVetMu() && $request->has('service_ids_submitted')) {
            $this->syncSelectedServices($record, $request->input('service_ids', []), false);
        }

        if (!empty($request->home_care_instruction)) {
            MedicalRecordAdvice::updateOrCreate(
                ['medical_record_id' => $record->id, 'category' => 'home_care'],
                [
                    'title' => 'Instruksi Perawatan di Rumah',
                    'instruction' => $request->home_care_instruction,
                    'urgency' => 'routine',
                    'visible_to_member' => true,
                ]
            );
        }

        if (!empty($request->warning_signs)) {
            MedicalRecordAdvice::updateOrCreate(
                ['medical_record_id' => $record->id, 'category' => 'warning_sign'],
                [
                    'title' => 'Tanda Bahaya (Kapan Harus Segera Kembali)',
                    'instruction' => $request->warning_signs,
                    'urgency' => 'urgent',
                    'visible_to_member' => true,
                ]
            );
        }

        if (!empty($request->followup_date)) {
            MedicalRecordFollowup::updateOrCreate(
                ['medical_record_id' => $record->id],
                [
                    'followup_type' => $record->service_type,
                    'scheduled_at' => Carbon::parse($request->followup_date),
                    'reason' => $request->followup_reason ?: 'Pemeriksaan evaluasi pasca terapi',
                    'status' => 'planned',
                ]
            );
        }

        if ($record->isVetMu()) {
            $this->billingService->syncFromMedicalRecord($record);
        }
    }

    /**
     * Persist selected VetService procedures onto MedicalRecordPlan rows and optionally re-sync billing.
     */
    public function syncSelectedServices(MedicalRecord $record, array $rawServiceIds, bool $syncBilling = true): int
    {
        if (!$record->isVetMu()) {
            return 0;
        }

        $record->plans()->whereNotNull('vet_service_id')->delete();
        $serviceIds = array_unique(array_filter(array_map('intval', $rawServiceIds)));
        $count = 0;

        if (!empty($serviceIds)) {
            $services = VetService::where('clinic_id', $record->clinic_id)
                ->whereIn('id', $serviceIds)
                ->get();

            foreach ($services as $svc) {
                MedicalRecordPlan::create([
                    'medical_record_id' => $record->id,
                    'vet_service_id' => $svc->id,
                    'plan_type' => 'procedure',
                    'description' => $svc->name,
                    'fee_amount' => $svc->price,
                    'priority' => 'routine',
                    'status' => 'completed',
                ]);
                $count++;
            }
        }

        if ($syncBilling) {
            $this->billingService->syncFromMedicalRecord($record);
        }

        return $count;
    }

    public function addPrescriptionItem(Request $request, MedicalRecord $record, User $actor): PrescriptionItem
    {
        $isRacikan = $request->boolean('is_racikan');

        if ($isRacikan) {
            $request->validate([
                'racikan_name' => 'required|string|max:255',
                'composition' => 'required|string|max:1000',
                'dosage_form' => 'required|string|max:50',
                'quantity_value' => 'required|integer|min:1',
                'quantity_unit' => 'required|string|max:30',
                'administration_route' => 'required|string|max:50',
                'frequency_value' => 'required|string|max:50',
                'duration_value' => 'required|string|max:50',
                'usage_instructions' => 'required|string|max:500',
                'warnings' => 'nullable|string|max:500',
                'vet_medicine_id' => 'nullable|exists:vet_medicines,id',
            ]);
        } else {
            $request->validate([
                'vet_medicine_id' => ($record->isVetMu() ? 'required' : 'nullable') . '|exists:vet_medicines,id',
                'medicine_name' => ($record->isVetMu() ? 'nullable' : 'required') . '|string|max:255',
                'medicine_id' => 'nullable|exists:medicines,id',
                'dosage_form' => 'required|string|max:50',
                'dose_value' => 'required|numeric|min:0.01',
                'dose_unit' => 'required|string|max:30',
                'dose_basis' => 'required|in:fixed,per_kg,other',
                'administration_route' => 'required|string|max:50',
                'frequency_value' => 'required|string|max:50',
                'duration_value' => 'required|string|max:50',
                'quantity_value' => 'nullable|integer|min:1',
                'quantity_unit' => 'nullable|string|max:30',
                'usage_instructions' => 'required|string|max:500',
                'warnings' => 'nullable|string|max:500',
            ]);
        }

        $prescription = Prescription::firstOrCreate(
            ['medical_record_id' => $record->id, 'status' => 'draft'],
            [
                'prescription_number' => Prescription::generatePrescriptionNumber(),
                'prescribed_by' => $actor->id,
                'prescription_type' => $isRacikan ? Prescription::TYPE_COMPOUNDED : Prescription::TYPE_REGULAR,
            ]
        );

        if ($prescription->prescription_type === Prescription::TYPE_MANUAL) {
            $prescription->update([
                'prescription_type' => $isRacikan ? Prescription::TYPE_COMPOUNDED : Prescription::TYPE_REGULAR,
            ]);
        }

        $vetMedicine = null;
        if ($record->isVetMu() && $request->filled('vet_medicine_id')) {
            $vetMedicine = VetMedicine::where('clinic_id', $record->clinic_id)
                ->find($request->vet_medicine_id);
            if (!$vetMedicine) {
                abort(403, 'Obat tidak terdaftar di Master Obat Klinik ini.');
            }
        }

        if ($isRacikan) {
            $item = PrescriptionItem::create([
                'prescription_id' => $prescription->id,
                'vet_medicine_id' => $vetMedicine?->id,
                'medicine_name_snapshot' => $request->racikan_name,
                'is_racikan' => true,
                'racikan_name' => $request->racikan_name,
                'composition' => $request->composition,
                'active_ingredient' => $request->composition,
                'dosage_form' => $request->dosage_form,
                'dose_value' => 1,
                'dose_unit' => $request->quantity_unit,
                'dose_basis' => 'fixed',
                'administration_route' => $request->administration_route,
                'frequency_value' => $request->frequency_value,
                'frequency_unit' => $request->input('frequency_unit', 'kali sehari'),
                'duration_value' => $request->duration_value,
                'duration_unit' => $request->input('duration_unit', 'hari'),
                'quantity_value' => $request->quantity_value,
                'quantity_unit' => $request->quantity_unit,
                'unit_price_snapshot' => $vetMedicine ? $vetMedicine->sell_price : null,
                'usage_instructions' => $request->usage_instructions,
                'warnings' => $request->warnings,
            ]);

            MedicalRecordAuditLog::log($record, $actor, 'prescription_item_added', "Menambahkan resep racikan: {$item->racikan_name}.");
        } else {
            $medicine = $request->medicine_id ? Medicine::find($request->medicine_id) : null;
            $medicineName = $vetMedicine?->name ?: $request->medicine_name;
            $dosageForm = $request->dosage_form ?: ($vetMedicine?->dosage_form ?: 'tablet');

            $item = PrescriptionItem::create([
                'prescription_id' => $prescription->id,
                'medicine_id' => $medicine?->id ?? $vetMedicine?->base_medicine_id,
                'vet_medicine_id' => $vetMedicine?->id,
                'medicine_name_snapshot' => $medicineName,
                'is_racikan' => false,
                'active_ingredient' => $vetMedicine?->active_ingredient ?? $medicine?->active_ingredient ?? $request->input('active_ingredient'),
                'dosage_form' => $dosageForm,
                'concentration_value' => $vetMedicine?->concentration_value ?? $medicine?->concentration_value ?? $request->input('concentration_value'),
                'concentration_unit' => $vetMedicine?->concentration_unit ?? $medicine?->concentration_unit ?? $request->input('concentration_unit'),
                'dose_value' => $request->dose_value,
                'dose_unit' => $request->dose_unit,
                'dose_basis' => $request->dose_basis,
                'administration_route' => $request->administration_route,
                'frequency_value' => $request->frequency_value,
                'frequency_unit' => $request->input('frequency_unit', 'kali sehari'),
                'duration_value' => $request->duration_value,
                'duration_unit' => $request->input('duration_unit', 'hari'),
                'quantity_value' => max(1, (int) ($request->quantity_value ?: 1)),
                'quantity_unit' => $request->input('quantity_unit') ?: ($vetMedicine?->unit ?: $dosageForm),
                'unit_price_snapshot' => $vetMedicine ? $vetMedicine->sell_price : null,
                'usage_instructions' => $request->usage_instructions,
                'warnings' => $request->warnings,
            ]);

            MedicalRecordAuditLog::log($record, $actor, 'prescription_item_added', "Menambahkan resep: {$item->medicine_name_snapshot}.");
        }

        $record->updateLastActiveStep(4);

        if ($record->isVetMu()) {
            $this->billingService->syncFromMedicalRecord($record);
        }

        return $item;
    }

    public function finalize(MedicalRecord $record, User $actor): void
    {
        if (!$record->diagnoses()->exists()) {
            throw new \RuntimeException('Validasi Gagal: Rekam medis wajib memiliki minimal satu diagnosis (Assessment) sebelum difinalisasi.');
        }

        if ((float) $record->weight <= 0) {
            throw new \RuntimeException('Validasi Gagal: Berat badan pasien (kg) wajib diukur dan dicatat pada Step Objective.');
        }

        DB::transaction(function () use ($record, $actor) {
            $record->update([
                'status' => MedicalRecord::STATUS_COMPLETED,
                'completed_at' => now(),
            ]);

            $prescriptions = $record->prescriptions()->where('status', 'draft')->get();
            foreach ($prescriptions as $rx) {
                if ($rx->isManual() || $rx->items()->exists()) {
                    $rx->update([
                        'status' => 'issued',
                        'issued_at' => now(),
                    ]);
                } else {
                    $rx->delete();
                }
            }

            if ($record->appointment) {
                $record->appointment->update(['status' => 'completed']);
            }

            MedicalRecordAuditLog::log(
                $record,
                $actor,
                'finalized',
                "Rekam Medis resmi difinalisasi dan diterbitkan oleh {$actor->name}."
            );

            if ($record->isVetMu()) {
                $this->billingService->syncFromMedicalRecord($record->fresh());
            }
        });
    }

    public function duplicatePrescriptionItem(PrescriptionItem $sourceItem, Prescription $targetPrescription): PrescriptionItem
    {
        $attributes = $sourceItem->only([
            'medicine_id',
            'vet_medicine_id',
            'medicine_name_snapshot',
            'is_racikan',
            'racikan_name',
            'composition',
            'active_ingredient',
            'dosage_form',
            'concentration_value',
            'concentration_unit',
            'dose_value',
            'dose_unit',
            'dose_basis',
            'administration_route',
            'frequency_value',
            'frequency_unit',
            'duration_value',
            'duration_unit',
            'quantity_value',
            'quantity_unit',
            'unit_price_snapshot',
            'usage_instructions',
            'warnings',
        ]);
        $attributes['prescription_id'] = $targetPrescription->id;

        return PrescriptionItem::create($attributes);
    }
}
