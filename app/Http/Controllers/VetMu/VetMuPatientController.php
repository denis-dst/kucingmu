<?php

namespace App\Http\Controllers\VetMu;

use App\Http\Controllers\Controller;
use App\Http\Controllers\VetMu\Concerns\ResolvesVetClinic;
use App\Models\Cat;
use App\Models\MedicalRecord;
use App\Models\VetMu\VetClient;
use App\Models\VetMu\VetPatient;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class VetMuPatientController extends Controller
{
    use ResolvesVetClinic;

    public function index(Request $request)
    {
        $clinic = $this->clinic($request);
        $search = trim((string) $request->input('search', ''));
        $species = $request->input('species', 'all');

        $query = VetPatient::where('clinic_id', $clinic->id)
            ->with(['client', 'linkedCat.ktamCard'])
            ->withCount('medicalRecords')
            ->latest();

        if ($species !== 'all' && array_key_exists($species, VetPatient::SPECIES_OPTIONS)) {
            $query->where('species', $species);
        }

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('patient_code', 'like', "%{$search}%")
                    ->orWhere('breed', 'like', "%{$search}%")
                    ->orWhereHas('client', fn ($cq) => $cq->where('name', 'like', "%{$search}%")->orWhere('phone', 'like', "%{$search}%"));
            });
        }

        $patients = $query->paginate(15)->withQueryString();
        $speciesOptions = VetPatient::SPECIES_OPTIONS;

        return view('vetmu.patients.index', compact('clinic', 'patients', 'speciesOptions', 'search', 'species'));
    }

    public function create(Request $request)
    {
        $clinic = $this->clinic($request);
        $clients = VetClient::where('clinic_id', $clinic->id)->orderBy('name')->get();
        $speciesOptions = VetPatient::SPECIES_OPTIONS;
        $canLinkKtakumu = $clinic->hasFeature('allow_ktakumu_linking');

        return view('vetmu.patients.create', compact('clinic', 'clients', 'speciesOptions', 'canLinkKtakumu'));
    }

    public function store(Request $request)
    {
        $clinic = $this->clinic($request);

        $data = $request->validate([
            'client_mode' => 'required|in:new,existing',
            'vet_client_id' => 'required_if:client_mode,existing|nullable|exists:vet_clients,id',
            'client_name' => 'required_if:client_mode,new|nullable|string|max:150',
            'client_phone' => 'nullable|string|max:40',
            'client_email' => 'nullable|email|max:150',
            'client_address' => 'nullable|string|max:500',
            'patient_name' => 'required|string|max:150',
            'species' => 'required|in:' . implode(',', array_keys(VetPatient::SPECIES_OPTIONS)),
            'breed' => 'nullable|string|max:100',
            'gender' => 'required|in:male,female,unknown',
            'date_of_birth' => 'nullable|date|before_or_equal:today',
            'age_label' => 'nullable|string|max:60',
            'color' => 'nullable|string|max:80',
            'allergies' => 'nullable|string|max:500',
            'vaccine_history' => 'nullable|string|max:500',
            'notes' => 'nullable|string|max:1000',
            'ktakumu_code' => 'nullable|string|max:80',
        ]);

        $linkedCat = null;
        if (!empty($data['ktakumu_code']) && $clinic->hasFeature('allow_ktakumu_linking')) {
            $code = trim($data['ktakumu_code']);
            $linkedCat = Cat::with('owner')
                ->where('unique_code', $code)
                ->orWhereHas('ktamCard', fn ($q) => $q->where('ktam_number', $code))
                ->first();

            if (!$linkedCat) {
                return back()->withInput()->withErrors([
                    'ktakumu_code' => "Kode KTAKuMu '{$code}' tidak ditemukan di database KucingMu.",
                ]);
            }
        }

        $patient = DB::transaction(function () use ($clinic, $data, $linkedCat) {
            if ($data['client_mode'] === 'existing' && !empty($data['vet_client_id'])) {
                $client = VetClient::where('clinic_id', $clinic->id)->findOrFail($data['vet_client_id']);
            } else {
                $client = VetClient::create([
                    'clinic_id' => $clinic->id,
                    'client_code' => VetClient::generateClientCode($clinic->id),
                    'name' => $data['client_name'],
                    'phone' => $data['client_phone'] ?? null,
                    'email' => $data['client_email'] ?? null,
                    'address' => $data['client_address'] ?? null,
                    'linked_user_id' => $linkedCat?->user_id,
                ]);
            }

            if ($linkedCat && !$client->linked_user_id) {
                $client->update(['linked_user_id' => $linkedCat->user_id]);
            }

            return VetPatient::create([
                'clinic_id' => $clinic->id,
                'vet_client_id' => $client->id,
                'patient_code' => VetPatient::generatePatientCode($clinic->id),
                'name' => $data['patient_name'],
                'species' => $data['species'],
                'breed' => $data['breed'] ?? null,
                'gender' => $data['gender'],
                'date_of_birth' => $data['date_of_birth'] ?? null,
                'age_label' => $data['age_label'] ?? null,
                'color' => $data['color'] ?? null,
                'allergies' => $data['allergies'] ?? null,
                'vaccine_history' => $data['vaccine_history'] ?? null,
                'notes' => $data['notes'] ?? null,
                'linked_cat_id' => $linkedCat?->id,
            ]);
        });

        return redirect()->route('vetmu.patients.show', $patient)
            ->with('success', "Pasien {$patient->name} ({$patient->patient_code}) berhasil didaftarkan.");
    }

    public function show(Request $request, VetPatient $patient)
    {
        $clinic = $this->clinic($request);
        if ((int) $patient->clinic_id !== (int) $clinic->id) {
            abort(403);
        }

        $patient->load(['client.linkedUser', 'linkedCat.ktamCard', 'linkedCat.owner']);
        $records = MedicalRecord::forClinic($clinic->id)
            ->where('vet_patient_id', $patient->id)
            ->with(['doctor', 'primaryDiagnosis', 'vetInvoice'])
            ->latest()
            ->get();

        $canLinkKtakumu = $clinic->hasFeature('allow_ktakumu_linking');

        return view('vetmu.patients.show', compact('clinic', 'patient', 'records', 'canLinkKtakumu'));
    }

    public function linkKtakumu(Request $request, VetPatient $patient)
    {
        $clinic = $this->clinic($request);
        if ((int) $patient->clinic_id !== (int) $clinic->id) {
            abort(403);
        }

        $data = $request->validate([
            'ktakumu_code' => 'required|string|max:80',
        ]);

        $code = trim($data['ktakumu_code']);
        $cat = Cat::with('owner')
            ->where('unique_code', $code)
            ->orWhereHas('ktamCard', fn ($q) => $q->where('ktam_number', $code))
            ->first();

        if (!$cat) {
            return back()->with('error', "Data kucing dengan kode KTAKuMu '{$code}' tidak ditemukan.");
        }

        DB::transaction(function () use ($patient, $cat) {
            $patient->update(['linked_cat_id' => $cat->id]);
            $patient->client?->update(['linked_user_id' => $cat->user_id]);

            // Sync existing medical records of this patient so linked member sees clinic history
            MedicalRecord::where('vet_patient_id', $patient->id)->update([
                'cat_id' => $cat->id,
                'member_id' => $cat->user_id,
            ]);
        });

        return redirect()->route('vetmu.patients.show', $patient)
            ->with('success', "Pasien {$patient->name} berhasil ditautkan ke KTAKuMu {$cat->unique_code} ({$cat->owner?->name}).");
    }

    public function unlinkKtakumu(Request $request, VetPatient $patient)
    {
        $clinic = $this->clinic($request);
        if ((int) $patient->clinic_id !== (int) $clinic->id) {
            abort(403);
        }

        DB::transaction(function () use ($patient) {
            $patient->update(['linked_cat_id' => null]);
            MedicalRecord::where('vet_patient_id', $patient->id)->update([
                'cat_id' => null,
                'member_id' => null,
            ]);
        });

        return redirect()->route('vetmu.patients.show', $patient)
            ->with('success', 'Tautan pasien ke Member/KTAKuMu berhasil dilepas.');
    }
}
