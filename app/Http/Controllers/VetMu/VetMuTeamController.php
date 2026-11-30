<?php

namespace App\Http\Controllers\VetMu;

use App\Http\Controllers\Controller;
use App\Http\Controllers\VetMu\Concerns\ResolvesVetClinic;
use App\Models\User;
use App\Models\VetMu\VetClinicUser;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class VetMuTeamController extends Controller
{
    use ResolvesVetClinic;

    public function index(Request $request)
    {
        $clinic = $this->clinic($request)->load('plan');
        $membership = $this->membership($request);

        $members = $clinic->clinicUsers()
            ->with('user')
            ->orderByRaw("CASE clinic_role WHEN 'owner' THEN 0 WHEN 'dokter' THEN 1 ELSE 2 END")
            ->orderBy('created_at')
            ->get();

        $doctorCount = $clinic->activeDoctorCount();
        $pharmacistCount = $clinic->activePharmacistCount();

        return view('vetmu.team.index', compact(
            'clinic',
            'membership',
            'members',
            'doctorCount',
            'pharmacistCount'
        ));
    }

    public function store(Request $request)
    {
        $clinic = $this->clinic($request)->load('plan');

        $data = $request->validate([
            'clinic_role' => 'required|in:dokter,farmasi',
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255',
            'phone' => 'nullable|string|max:30',
            'password' => 'nullable|string|min:8',
            'license_number' => 'nullable|string|max:100',
            'specialization' => 'nullable|string|max:120',
        ]);

        if ($data['clinic_role'] === VetClinicUser::ROLE_DOKTER) {
            $remaining = $clinic->doctorQuotaRemaining();
            if ($remaining !== null && $remaining <= 0) {
                return back()->withInput()->with('error', "Kuota akun Dokter pada paket {$clinic->plan?->name} sudah penuh ({$clinic->plan?->max_doctors} akun). Upgrade paket untuk menambah dokter.");
            }
        } else {
            $remaining = $clinic->pharmacistQuotaRemaining();
            if ($remaining !== null && $remaining <= 0) {
                return back()->withInput()->with('error', "Kuota akun Farmasi pada paket {$clinic->plan?->name} sudah penuh ({$clinic->plan?->max_pharmacists} akun). Upgrade paket untuk menambah tenaga farmasi.");
            }
        }

        $email = strtolower(trim($data['email']));
        $existingUser = User::where('email', $email)->first();

        if (!$existingUser && empty($data['password'])) {
            return back()->withInput()->withErrors([
                'password' => 'Kata sandi wajib diisi untuk membuat akun staf baru.',
            ]);
        }

        if ($existingUser && VetClinicUser::where('clinic_id', $clinic->id)->where('user_id', $existingUser->id)->exists()) {
            return back()->withInput()->with('error', 'Email tersebut sudah terdaftar dalam tim klinik ini.');
        }

        DB::transaction(function () use ($clinic, $data, $email, $existingUser) {
            $staffUser = $existingUser ?: User::create([
                'name' => $data['name'],
                'email' => $email,
                'phone' => $data['phone'] ?? null,
                'password' => Hash::make($data['password']),
                'role' => 'member',
                'roles' => ['member'],
            ]);

            VetClinicUser::create([
                'clinic_id' => $clinic->id,
                'user_id' => $staffUser->id,
                'clinic_role' => $data['clinic_role'],
                'can_act_as_doctor' => $data['clinic_role'] === VetClinicUser::ROLE_DOKTER,
                'can_act_as_pharmacist' => $data['clinic_role'] === VetClinicUser::ROLE_FARMASI,
                'license_number' => $data['license_number'] ?? null,
                'specialization' => $data['specialization'] ?? null,
                'is_active' => true,
                'joined_at' => now(),
            ]);
        });

        return redirect()->route('vetmu.team.index')
            ->with('success', "Akun {$data['clinic_role']} atas nama {$data['name']} berhasil didaftarkan ke klinik.");
    }

    public function updateOwnerCapabilities(Request $request)
    {
        $clinic = $this->clinic($request)->load('plan');
        $membership = $this->membership($request);

        $wantDoctor = $request->boolean('can_act_as_doctor');
        $wantPharmacist = $request->boolean('can_act_as_pharmacist');

        if ($wantDoctor && !$membership->can_act_as_doctor) {
            $rem = $clinic->doctorQuotaRemaining();
            if ($rem !== null && $rem <= 0) {
                return back()->with('error', 'Kuota peran Dokter di paket klinik Anda saat ini sudah penuh.');
            }
        }

        if ($wantPharmacist && !$membership->can_act_as_pharmacist) {
            $rem = $clinic->pharmacistQuotaRemaining();
            if ($rem !== null && $rem <= 0) {
                return back()->with('error', 'Kuota peran Farmasi di paket klinik Anda saat ini sudah penuh.');
            }
        }

        $membership->update([
            'can_act_as_doctor' => $wantDoctor,
            'can_act_as_pharmacist' => $wantPharmacist,
            'license_number' => $request->input('license_number', $membership->license_number),
        ]);

        return redirect()->route('vetmu.team.index')->with('success', 'Peran klinis Owner Klinik berhasil diperbarui.');
    }

    public function toggleStatus(Request $request, VetClinicUser $member)
    {
        $clinic = $this->clinic($request)->load('plan');

        if ((int) $member->clinic_id !== (int) $clinic->id) {
            abort(403);
        }

        if ($member->isOwner()) {
            return back()->with('error', 'Akun Owner utama tidak dapat dinonaktifkan.');
        }

        $nextActive = !$member->is_active;
        if ($nextActive) {
            if ($member->clinic_role === VetClinicUser::ROLE_DOKTER) {
                $rem = $clinic->doctorQuotaRemaining();
                if ($rem !== null && $rem <= 0) {
                    return back()->with('error', 'Kuota akun Dokter penuh. Nonaktifkan akun lain atau upgrade paket.');
                }
            } elseif ($member->clinic_role === VetClinicUser::ROLE_FARMASI) {
                $rem = $clinic->pharmacistQuotaRemaining();
                if ($rem !== null && $rem <= 0) {
                    return back()->with('error', 'Kuota akun Farmasi penuh. Nonaktifkan akun lain atau upgrade paket.');
                }
            }
        }

        $member->update(['is_active' => $nextActive]);

        return redirect()->route('vetmu.team.index')
            ->with('success', $nextActive ? "Akun {$member->user?->name} diaktifkan kembali." : "Akun {$member->user?->name} dinonaktifkan dari klinik.");
    }
}
