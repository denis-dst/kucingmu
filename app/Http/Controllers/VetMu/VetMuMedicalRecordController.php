<?php

namespace App\Http\Controllers\VetMu;

use App\Http\Controllers\Controller;
use App\Http\Controllers\VetMu\Concerns\ResolvesVetClinic;
use App\Models\MedicalRecord;
use App\Models\MedicalRecordAuditLog;
use App\Models\MedicalRecordSubjective;
use App\Models\Prescription;
use App\Models\PrescriptionItem;
use App\Models\VetMu\VetClient;
use App\Models\VetMu\VetMedicine;
use App\Models\VetMu\VetPatient;
use App\Models\VetMu\VetService;
use App\Services\VetMu\ClinicBillingService;
use App\Services\VetMu\SoapExaminationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class VetMuMedicalRecordController extends Controller
{
    use ResolvesVetClinic;

    public function __construct(
        protected SoapExaminationService $soapService,
        protected ClinicBillingService $billingService
    ) {
    }

    protected function ensureRecordBelongsToClinic(Request $request, MedicalRecord $record): void
    {
        $clinic = $this->clinic($request);
        if ((int) $record->clinic_id !== (int) $clinic->id) {
            abort(403, 'Rekam medis ini bukan milik klinik aktif Anda.');
        }
    }

    public function index(Request $request)
    {
        $clinic = $this->clinic($request);
        $membership = $this->membership($request);

        $query = MedicalRecord::forClinic($clinic->id)
            ->with(['vetPatient.client', 'doctor', 'primaryDiagnosis', 'prescriptions', 'vetInvoice'])
            ->latest('created_at');

        if ($request->filled('status') && $request->status !== 'all') {
            $query->where('status', $request->status);
        }

        if ($request->filled('service_type') && $request->service_type !== 'all') {
            $query->where('service_type', $request->service_type);
        }

        if ($request->filled('search')) {
            $search = trim((string) $request->search);
            $query->where(function ($q) use ($search) {
                $q->where('record_number', 'like', "%{$search}%")
                    ->orWhere('chief_complaint', 'like', "%{$search}%")
                    ->orWhereHas('vetPatient', function ($pq) use ($search) {
                        $pq->where('name', 'like', "%{$search}%")
                            ->orWhere('patient_code', 'like', "%{$search}%")
                            ->orWhere('breed', 'like', "%{$search}%");
                    })
                    ->orWhereHas('vetClient', function ($cq) use ($search) {
                        $cq->where('name', 'like', "%{$search}%")
                            ->orWhere('phone', 'like', "%{$search}%");
                    });
            });
        }

        $records = $query->paginate(12)->withQueryString();

        $stats = [
            'in_progress' => MedicalRecord::forClinic($clinic->id)->whereIn('status', ['draft', 'in_progress'])->count(),
            'completed' => MedicalRecord::forClinic($clinic->id)->where('status', 'completed')->count(),
            'total_issued_rx' => Prescription::whereHas('medicalRecord', fn ($q) => $q->forClinic($clinic->id))
                ->where('status', 'issued')
                ->count(),
            'monthly_used' => $clinic->monthlyMedicalRecordCount(),
            'monthly_limit' => $clinic->plan?->max_records_per_month,
        ];

        return view('vetmu.medical-records.index', compact('clinic', 'membership', 'records', 'stats'));
    }

    public function create(Request $request)
    {
        $clinic = $this->clinic($request);
        $this->ensureCanEditClinical($request);

        $selectedPatientId = old('vet_patient_id') ?: $request->input('patient_id');
        $selectedPatient = $selectedPatientId
            ? VetPatient::where('clinic_id', $clinic->id)->with('client')->find($selectedPatientId)
            : null;

        $patients = VetPatient::where('clinic_id', $clinic->id)
            ->with('client')
            ->orderBy('name')
            ->get();

        $patientsData = $patients->map(function ($p) {
            return [
                'id' => $p->id,
                'name' => $p->name,
                'patient_code' => $p->patient_code,
                'species_label' => $p->species_label,
                'breed' => $p->breed ?: '-',
                'gender_label' => $p->gender_label,
                'age_text' => $p->age_text,
                'owner_name' => $p->client?->name ?? '-',
                'owner_phone' => $p->client?->phone ?? '-',
                'search_text' => strtolower(implode(' ', [
                    $p->name,
                    $p->patient_code,
                    $p->species_label,
                    $p->breed ?? '',
                    $p->client?->name ?? '',
                    $p->client?->phone ?? '',
                ])),
            ];
        })->values();

        $speciesOptions = VetPatient::SPECIES_OPTIONS;
        $remainingQuota = $clinic->monthlyRecordQuotaRemaining();

        return view('vetmu.medical-records.create', compact(
            'clinic',
            'selectedPatient',
            'patients',
            'patientsData',
            'speciesOptions',
            'remainingQuota'
        ));
    }

    public function store(Request $request)
    {
        $clinic = $this->clinic($request);
        $this->ensureCanEditClinical($request);

        $remainingQuota = $clinic->monthlyRecordQuotaRemaining();
        if ($remainingQuota !== null && $remainingQuota <= 0) {
            return back()->withInput()->with('error', "Kuota rekam medis bulan ini untuk paket {$clinic->plan?->name} telah tercapai. Silakan upgrade paket untuk melanjutkan.");
        }

        $patientMode = $request->input('patient_mode', 'existing');

        if ($patientMode === 'quick_new') {
            $request->validate([
                'client_name' => 'required|string|max:150',
                'client_phone' => 'nullable|string|max:40',
                'patient_name' => 'required|string|max:150',
                'species' => 'required|in:' . implode(',', array_keys(VetPatient::SPECIES_OPTIONS)),
                'breed' => 'nullable|string|max:100',
                'gender' => 'required|in:male,female,unknown',
                'age_label' => 'nullable|string|max:60',
                'service_type' => 'required|in:clinic,online',
                'chief_complaint' => 'required|string|max:1000',
            ]);
        } else {
            $request->validate([
                'vet_patient_id' => 'required|exists:vet_patients,id',
                'service_type' => 'required|in:clinic,online',
                'chief_complaint' => 'required|string|max:1000',
            ]);
        }

        DB::beginTransaction();
        try {
            if ($patientMode === 'quick_new') {
                $client = VetClient::create([
                    'clinic_id' => $clinic->id,
                    'client_code' => VetClient::generateClientCode($clinic->id),
                    'name' => $request->client_name,
                    'phone' => $request->client_phone,
                ]);

                $patient = VetPatient::create([
                    'clinic_id' => $clinic->id,
                    'vet_client_id' => $client->id,
                    'patient_code' => VetPatient::generatePatientCode($clinic->id),
                    'name' => $request->patient_name,
                    'species' => $request->species,
                    'breed' => $request->breed,
                    'gender' => $request->gender,
                    'age_label' => $request->age_label,
                ]);
            } else {
                $patient = VetPatient::where('clinic_id', $clinic->id)
                    ->with(['client', 'linkedCat'])
                    ->findOrFail($request->vet_patient_id);
                $client = $patient->client;
            }

            $linkToMember = $clinic->hasFeature('allow_ktakumu_linking') && $patient->linked_cat_id;

            $record = MedicalRecord::create([
                'clinic_id' => $clinic->id,
                'record_number' => MedicalRecord::generateRecordNumber(),
                'cat_id' => $linkToMember ? $patient->linked_cat_id : null,
                'vet_client_id' => $client?->id,
                'vet_patient_id' => $patient->id,
                'member_id' => $linkToMember ? ($patient->linkedCat?->user_id ?? $client?->linked_user_id) : null,
                'vet_id' => $request->user()->id,
                'service_type' => $request->service_type,
                'clinic_name' => $clinic->name,
                'status' => MedicalRecord::STATUS_IN_PROGRESS,
                'chief_complaint' => $request->chief_complaint,
                'weight' => 0.00,
                'temperature' => 0.0,
                'general_condition' => 'Dalam Pemeriksaan',
                'started_at' => now(),
                'created_by' => $request->user()->id,
            ]);

            MedicalRecordSubjective::create([
                'medical_record_id' => $record->id,
                'member_complaint' => $request->chief_complaint,
                'symptom_onset' => $request->input('symptom_onset', 'Baru-baru ini'),
                'appetite_history' => 'Normal',
                'drinking_history' => 'Normal',
                'urination_history' => 'Normal',
                'defecation_history' => 'Normal',
            ]);

            Prescription::create([
                'prescription_number' => Prescription::generatePrescriptionNumber(),
                'medical_record_id' => $record->id,
                'prescribed_by' => $request->user()->id,
                'status' => 'draft',
            ]);

            MedicalRecordAuditLog::log(
                $record,
                $request->user(),
                'created',
                "Pemeriksaan SOAP baru dimulai di {$clinic->name} oleh {$request->user()->name}."
            );

            DB::commit();

            return redirect()->route('vetmu.medical-records.examine', $record)
                ->with('success', "Pemeriksaan #{$record->record_number} berhasil dimulai.");
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error('Gagal membuat rekam medis VetMu: ' . $e->getMessage());

            return redirect()->back()->withInput()->with('error', 'Gagal memulai pemeriksaan: ' . $e->getMessage());
        }
    }

    public function stepper(Request $request, MedicalRecord $record)
    {
        $this->ensureRecordBelongsToClinic($request, $record);
        $clinic = $this->clinic($request);
        $membership = $this->membership($request);

        $record->load([
            'vetPatient.client',
            'vetPatient.linkedCat.ktamCard',
            'subjective',
            'objectives',
            'diagnoses',
            'plans.vetService',
            'prescriptions.items.vetMedicine',
            'prescriptions.items.medicine',
            'advices',
            'followups',
            'auditLogs.actor',
        ]);

        $previousRecords = MedicalRecord::forClinic($clinic->id)
            ->where('vet_patient_id', $record->vet_patient_id)
            ->where('id', '!=', $record->id)
            ->where('status', 'completed')
            ->with(['doctor', 'primaryDiagnosis', 'prescriptions.items'])
            ->latest('completed_at')
            ->take(5)
            ->get();

        // Prescriptions strictly source active clinic medicines configured in /vetmu/app/medicines
        $clinicMedicines = VetMedicine::where('clinic_id', $clinic->id)->active()->orderBy('name')->get();

        $medicinesCatalog = $clinicMedicines->map(fn ($m) => [
            'id' => $m->base_medicine_id,
            'vet_medicine_id' => $m->id,
            'name' => $m->name,
            'active_ingredient' => $m->active_ingredient,
            'dosage_form' => $m->dosage_form ?: 'tablet',
            'concentration_value' => $m->concentration_value,
            'concentration_unit' => $m->concentration_unit,
            'unit' => $m->unit ?: ($m->dosage_form ?: 'tablet'),
            'sell_price' => (float) $m->sell_price,
            'compounding_fee' => (float) $m->compounding_fee,
            'stock_qty' => (float) $m->stock_qty,
            'track_stock' => (bool) $m->track_stock,
            'label' => $m->name
                . ' (' . ($m->dosage_form ?: 'tablet') . ') - Rp '
                . number_format((float) $m->sell_price, 0, ',', '.')
                . '/' . ($m->unit ?: ($m->dosage_form ?: 'tablet'))
                . ($m->track_stock ? ' (Stok: ' . rtrim(rtrim(number_format((float) $m->stock_qty, 2, '.', ''), '0'), '.') . ')' : ''),
            'search_text' => strtolower(trim($m->name . ' ' . ($m->active_ingredient ?? '') . ' ' . $m->dosage_form . ' ' . $m->unit)),
        ])->values();

        $clinicServices = VetService::where('clinic_id', $clinic->id)->active()->orderBy('category')->orderBy('name')->get();

        $canCopyAndRacikan = $clinic->hasFeature('allow_prescription_copy_racikan');
        $copyablePrescriptionsData = collect();

        if ($canCopyAndRacikan) {
            $copyablePrescriptions = Prescription::whereHas('medicalRecord', fn ($q) => $q->forClinic($clinic->id))
                ->whereHas('items')
                ->where('medical_record_id', '!=', $record->id)
                ->with([
                    'medicalRecord.vetPatient.client',
                    'medicalRecord.primaryDiagnosis',
                    'items',
                    'doctor',
                ])
                ->latest('id')
                ->take(50)
                ->get();

            $copyablePrescriptionsData = $copyablePrescriptions->map(function ($rx) {
                $patient = $rx->medicalRecord->vetPatient ?? null;
                $primaryDiag = $rx->medicalRecord->primaryDiagnosis ?? null;

                return [
                    'id' => $rx->id,
                    'prescription_number' => $rx->prescription_number,
                    'type' => $rx->prescription_type ?: 'regular',
                    'type_label' => $rx->type_label,
                    'patient_name' => $patient?->name ?? 'Pasien',
                    'species_label' => $patient?->species_label ?? '-',
                    'owner_name' => $patient?->client?->name ?? '-',
                    'doctor_name' => $rx->doctor?->name ?? '-',
                    'diagnosis_name' => $primaryDiag->diagnosis_name ?? 'Pemeriksaan Klinis',
                    'date_formatted' => $rx->created_at ? $rx->created_at->format('d M Y') : '-',
                    'items_count' => $rx->items->count(),
                    'items' => $rx->items->map(function ($item) {
                        return [
                            'id' => $item->id,
                            'name' => $item->is_racikan ? ($item->racikan_name ?: $item->medicine_name_snapshot) : $item->medicine_name_snapshot,
                            'is_racikan' => (bool) $item->is_racikan,
                            'dosage_form' => $item->dosage_form,
                            'composition' => $item->composition,
                            'instructions' => $item->usage_instructions,
                            'summary' => ($item->is_racikan ? 'Racikan: ' : 'Dosis: ') .
                                ($item->is_racikan ? $item->dosage_form : ($item->dose_value . ' ' . $item->dose_unit)) .
                                ' - ' . $item->frequency_value . ' - ' . $item->duration_value,
                        ];
                    }),
                    'search_text' => strtolower(
                        ($patient?->name ?? '') . ' ' .
                        ($patient?->client?->name ?? '') . ' ' .
                        $rx->prescription_number . ' ' .
                        ($primaryDiag->diagnosis_name ?? '') . ' ' .
                        $rx->items->pluck('medicine_name_snapshot')->join(' ') . ' ' .
                        $rx->items->pluck('racikan_name')->join(' ')
                    ),
                ];
            })->values();
        }

        $activeStep = $request->query('step');
        if (!$activeStep || !in_array((int) $activeStep, [1, 2, 3, 4, 5])) {
            $activeStep = $record->determineLastFilledStep();
        }

        return view('vetmu.medical-records.examine', compact(
            'clinic',
            'membership',
            'record',
            'previousRecords',
            'medicinesCatalog',
            'clinicServices',
            'canCopyAndRacikan',
            'copyablePrescriptionsData',
            'activeStep'
        ));
    }

    public function touchStep(Request $request, MedicalRecord $record)
    {
        $this->ensureRecordBelongsToClinic($request, $record);

        $step = (int) $request->input('step', 1);
        if ($step >= 1 && $step <= 5) {
            $record->updateLastActiveStep($step);
        }

        return response()->json(['status' => 'success', 'step' => $step]);
    }

    public function syncServices(Request $request, MedicalRecord $record)
    {
        $this->ensureRecordBelongsToClinic($request, $record);
        $this->ensureCanEditClinical($request);

        if (!$record->canBeEditedBy($request->user())) {
            return response()->json(['status' => 'error', 'message' => 'Rekam medis sudah difinalisasi.'], 403);
        }

        $data = $request->validate([
            'service_ids' => 'nullable|array',
            'service_ids.*' => 'integer|exists:vet_services,id',
        ]);

        $count = $this->soapService->syncSelectedServices($record, $data['service_ids'] ?? [], true);

        return response()->json([
            'status' => 'success',
            'count' => $count,
        ]);
    }

    public function saveStep(Request $request, MedicalRecord $record, string $step)
    {
        $this->ensureRecordBelongsToClinic($request, $record);
        $this->ensureCanEditClinical($request);

        if (!$record->canBeEditedBy($request->user())) {
            abort(403, 'Rekam Medis sudah difinalisasi atau tidak dapat diubah.');
        }

        DB::beginTransaction();
        try {
            match ($step) {
                'subjective' => $this->soapService->saveSubjective($request, $record),
                'objective' => $this->soapService->saveObjective($request, $record, 150.0),
                'assessment' => $this->soapService->saveAssessment($request, $record),
                'plan' => $this->soapService->savePlan($request, $record),
                default => throw new \InvalidArgumentException("Langkah SOAP '{$step}' tidak dikenali."),
            };

            MedicalRecordAuditLog::log(
                $record,
                $request->user(),
                'updated_draft',
                "Staf klinis ({$request->user()->name}) memperbarui catatan step '{$step}'."
            );

            $nextStep = match ($step) {
                'subjective' => 2,
                'objective' => 3,
                'assessment' => 4,
                default => 5,
            };

            $record->updateLastActiveStep($nextStep);
            DB::commit();

            return redirect()->route('vetmu.medical-records.examine', ['record' => $record->id, 'step' => $nextStep])
                ->with('success', 'Data step ' . ucfirst($step) . " tersimpan. Melanjutkan ke langkah {$nextStep}.");
        } catch (\Throwable $e) {
            DB::rollBack();

            return redirect()->back()->withInput()->with('error', 'Gagal menyimpan step: ' . $e->getMessage());
        }
    }

    public function addPrescriptionItem(Request $request, MedicalRecord $record)
    {
        $this->ensureRecordBelongsToClinic($request, $record);
        $this->ensureCanEditClinical($request);
        $clinic = $this->clinic($request);

        if ($request->boolean('is_racikan') && !$clinic->hasFeature('allow_prescription_copy_racikan')) {
            return redirect()->back()->with('error', 'Fitur resep racikan hanya tersedia pada paket yang mengaktifkannya.');
        }

        $item = $this->soapService->addPrescriptionItem($request, $record, $request->user());

        return redirect()->route('vetmu.medical-records.examine', ['record' => $record->id, 'step' => 4])
            ->with('success', "Obat {$item->medicine_name_snapshot} berhasil ditambahkan ke resep.");
    }

    public function setPrescriptionMode(Request $request, MedicalRecord $record)
    {
        $this->ensureRecordBelongsToClinic($request, $record);
        $this->ensureCanEditClinical($request);

        $request->validate([
            'prescription_type' => 'required|in:regular,compounded,manual',
            'notes' => 'nullable|string|max:1000',
        ]);

        $prescription = Prescription::firstOrCreate(
            ['medical_record_id' => $record->id, 'status' => 'draft'],
            [
                'prescription_number' => Prescription::generatePrescriptionNumber(),
                'prescribed_by' => $request->user()->id,
            ]
        );

        $prescription->update([
            'prescription_type' => $request->prescription_type,
            'notes' => $request->notes,
        ]);

        $record->updateLastActiveStep(4);

        return redirect()->route('vetmu.medical-records.examine', ['record' => $record->id, 'step' => 4])
            ->with('success', "Mode resep disetel ke {$prescription->type_label}.");
    }

    public function deletePrescriptionItem(Request $request, PrescriptionItem $item)
    {
        $record = $item->prescription->medicalRecord;
        $this->ensureRecordBelongsToClinic($request, $record);
        $this->ensureCanEditClinical($request);

        $name = $item->medicine_name_snapshot;
        $item->delete();
        $this->billingService->syncFromMedicalRecord($record);

        return redirect()->route('vetmu.medical-records.examine', ['record' => $record->id, 'step' => 4])
            ->with('success', "Obat '{$name}' dihapus dari draft resep.");
    }

    public function copyPrescription(Request $request, MedicalRecord $record)
    {
        $this->ensureRecordBelongsToClinic($request, $record);
        $this->ensureCanEditClinical($request);
        $clinic = $this->clinic($request);

        if (!$clinic->hasFeature('allow_prescription_copy_racikan')) {
            return redirect()->back()->with('error', 'Fitur Salin Resep tersedia pada paket yang mengaktifkannya.');
        }

        $request->validate([
            'prescription_id' => 'nullable|exists:prescriptions,id',
            'prescription_item_id' => 'nullable|exists:prescription_items,id',
        ]);

        $targetPrescription = Prescription::firstOrCreate(
            ['medical_record_id' => $record->id, 'status' => 'draft'],
            [
                'prescription_number' => Prescription::generatePrescriptionNumber(),
                'prescribed_by' => $request->user()->id,
                'prescription_type' => Prescription::TYPE_REGULAR,
            ]
        );

        if ($request->filled('prescription_item_id')) {
            $sourceItem = PrescriptionItem::with('prescription.medicalRecord')->findOrFail($request->prescription_item_id);
            if ((int) $sourceItem->prescription->medicalRecord->clinic_id !== (int) $clinic->id) {
                abort(403, 'Tidak dapat menyalin resep dari klinik lain.');
            }
            $this->soapService->duplicatePrescriptionItem($sourceItem, $targetPrescription);
        } elseif ($request->filled('prescription_id')) {
            $sourcePrescription = Prescription::with(['items', 'medicalRecord'])->findOrFail($request->prescription_id);
            if ((int) $sourcePrescription->medicalRecord->clinic_id !== (int) $clinic->id) {
                abort(403, 'Tidak dapat menyalin resep dari klinik lain.');
            }
            foreach ($sourcePrescription->items as $item) {
                $this->soapService->duplicatePrescriptionItem($item, $targetPrescription);
            }
        }

        $this->billingService->syncFromMedicalRecord($record);

        return redirect()->route('vetmu.medical-records.examine', ['record' => $record->id, 'step' => 4])
            ->with('success', 'Resep berhasil disalin ke pemeriksaan ini.');
    }

    public function finalize(Request $request, MedicalRecord $record)
    {
        $this->ensureRecordBelongsToClinic($request, $record);
        $this->ensureCanEditClinical($request);

        try {
            $this->soapService->finalize($record, $request->user());

            return redirect()->route('vetmu.medical-records.show', $record)
                ->with('success', "Rekam Medis #{$record->record_number} resmi difinalisasi. Lanjutkan pembayaran di Kasir sebelum pengambilan obat di Farmasi.");
        } catch (\Throwable $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }
    }

    public function show(Request $request, MedicalRecord $record)
    {
        $this->ensureRecordBelongsToClinic($request, $record);
        $clinic = $this->clinic($request);
        $membership = $this->membership($request);

        $record->load([
            'vetPatient.client',
            'vetPatient.linkedCat.ktamCard',
            'doctor',
            'subjective',
            'objectives',
            'diagnoses',
            'plans.vetService',
            'prescriptions.items',
            'advices',
            'followups',
            'auditLogs.actor',
            'vetInvoice',
        ]);

        return view('vetmu.medical-records.show', compact('clinic', 'membership', 'record'));
    }

    public function amend(Request $request, MedicalRecord $record)
    {
        $this->ensureRecordBelongsToClinic($request, $record);
        $this->ensureCanEditClinical($request);

        if (!$record->isCompleted()) {
            return redirect()->back()->with('error', 'Amendemen hanya dapat dibuat untuk rekam medis yang telah difinalisasi.');
        }

        $request->validate([
            'amendment_reason' => 'required|string|min:10|max:1000',
            'amended_notes' => 'required|string',
            'internal_notes' => 'nullable|string',
        ]);

        $oldNotes = $record->treatment_notes;
        $record->update([
            'treatment_notes' => $request->amended_notes,
            'internal_notes' => $request->internal_notes ?: $record->internal_notes,
        ]);

        MedicalRecordAuditLog::log(
            $record,
            $request->user(),
            'amended',
            $request->amendment_reason,
            ['previous_treatment_notes' => $oldNotes, 'new_treatment_notes' => $request->amended_notes]
        );

        return redirect()->route('vetmu.medical-records.show', $record)
            ->with('success', 'Amendemen rekam medis berhasil dicatat.');
    }

    public function printSheet(Request $request, MedicalRecord $record)
    {
        $this->ensureRecordBelongsToClinic($request, $record);
        $clinic = $this->clinic($request);

        $record->load([
            'vetPatient.client',
            'doctor',
            'subjective',
            'objectives',
            'diagnoses',
            'plans',
            'prescriptions.items',
            'advices',
            'followups',
        ]);

        return view('vetmu.medical-records.print', compact('clinic', 'record'));
    }

    public function destroy(Request $request, MedicalRecord $record)
    {
        $this->ensureRecordBelongsToClinic($request, $record);
        if (!$record->canBeDeletedBy($request->user())) {
            abort(403, 'Anda tidak berwenang menghapus rekam medis ini.');
        }

        $recordNumber = $record->record_number;
        MedicalRecordAuditLog::log($record, $request->user(), 'deleted', "Rekam medis #{$recordNumber} dihapus oleh {$request->user()->name}.");
        $record->delete();

        return redirect()->route('vetmu.medical-records.index')->with('success', "Rekam medis #{$recordNumber} dihapus.");
    }
}
