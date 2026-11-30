<?php

namespace App\Http\Controllers\VetMu\Concerns;

use App\Models\VetMu\VetClinic;
use App\Models\VetMu\VetClinicUser;
use Illuminate\Http\Request;

trait ResolvesVetClinic
{
    protected function clinic(Request $request): VetClinic
    {
        /** @var VetClinic|null $clinic */
        $clinic = $request->attributes->get('vetClinic');
        if (!$clinic) {
            abort(403, 'Konteks klinik VetMu tidak ditemukan.');
        }

        return $clinic;
    }

    protected function membership(Request $request): VetClinicUser
    {
        /** @var VetClinicUser|null $membership */
        $membership = $request->attributes->get('vetMembership');
        if (!$membership) {
            abort(403, 'Keanggotaan klinik VetMu tidak ditemukan.');
        }

        return $membership;
    }

    protected function ensureCanEditClinical(Request $request): void
    {
        if (!$this->membership($request)->canEditSoap()) {
            abort(403, 'Hanya Dokter Hewan klinik atau Owner yang berperan sebagai dokter yang dapat mengubah rekam medis.');
        }
    }

    protected function ensureCanDispensePharmacy(Request $request): void
    {
        if (!$this->membership($request)->canDispensePharmacy()) {
            abort(403, 'Hanya Tenaga Farmasi klinik atau Owner yang berperan sebagai farmasi yang dapat menyerahkan obat.');
        }
    }
}
