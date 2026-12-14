<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private function addIndexSafely(string $table, array $columns, string $name): void
    {
        if (!Schema::hasTable($table)) {
            return;
        }

        try {
            Schema::table($table, function (Blueprint $table) use ($columns, $name) {
                $table->index($columns, $name);
            });
        } catch (\Throwable) {
        }
    }

    private function dropIndexSafely(string $table, string $name): void
    {
        if (!Schema::hasTable($table)) {
            return;
        }

        try {
            Schema::table($table, function (Blueprint $table) use ($name) {
                $table->dropIndex($name);
            });
        } catch (\Throwable) {
        }
    }

    public function up(): void
    {
        $this->addIndexSafely('cats', ['user_id', 'deleted_at', 'created_at'], 'cats_owner_deleted_created_idx');
        $this->addIndexSafely('cats', ['deleted_at', 'status', 'created_at'], 'cats_deleted_status_created_idx');
        $this->addIndexSafely('cats', ['wilayah_code', 'deleted_at'], 'cats_wilayah_deleted_idx');
        $this->addIndexSafely('cats', ['verified_by', 'verified_at'], 'cats_verified_by_at_idx');

        $this->addIndexSafely('appointments', ['cat_id', 'date', 'status'], 'appointments_cat_date_status_idx');
        $this->addIndexSafely('appointments', ['clinic_id', 'date', 'status'], 'appointments_clinic_date_status_idx');

        $this->addIndexSafely('medical_records', ['cat_id', 'deleted_at', 'created_at'], 'medical_records_cat_deleted_created_idx');
        $this->addIndexSafely('medical_records', ['clinic_id', 'status', 'created_at'], 'medical_records_clinic_status_created_idx');
        $this->addIndexSafely('medical_records', ['vet_id', 'deleted_at', 'created_at'], 'medical_records_vet_deleted_created_idx');
        $this->addIndexSafely('medical_records', ['appointment_id', 'deleted_at'], 'medical_records_appointment_deleted_idx');

        $this->addIndexSafely('ktam_cards', ['verified_by', 'ktam_number'], 'ktam_cards_verifier_number_idx');

        $this->addIndexSafely('peta_anabuls', ['status', 'ownership_type', 'created_at'], 'peta_status_ownership_created_idx');
        $this->addIndexSafely('peta_anabuls', ['status', 'province', 'city'], 'peta_status_province_city_idx');
        $this->addIndexSafely('temu_anabuls', ['status', 'type', 'incident_date'], 'temu_status_type_incident_idx');
        $this->addIndexSafely('temu_anabuls', ['province', 'city', 'incident_date'], 'temu_province_city_incident_idx');

        $this->addIndexSafely('social_posts', ['is_active', 'created_at', 'id'], 'social_posts_active_created_idx');
        $this->addIndexSafely('social_comments', ['social_post_id', 'created_at'], 'social_comments_post_created_idx');
        $this->addIndexSafely('social_likes', ['social_post_id', 'user_id'], 'social_likes_post_user_idx');

        $this->addIndexSafely('prescriptions', ['medical_record_id', 'status', 'dispensed_at'], 'prescriptions_record_status_dispense_idx');
        $this->addIndexSafely('vet_invoices', ['clinic_id', 'status', 'paid_at'], 'vet_invoices_clinic_status_paid_idx');
        $this->addIndexSafely('vet_patients', ['clinic_id', 'status', 'created_at'], 'vet_patients_clinic_status_created_idx');
    }

    public function down(): void
    {
        $this->dropIndexSafely('vet_patients', 'vet_patients_clinic_status_created_idx');
        $this->dropIndexSafely('vet_invoices', 'vet_invoices_clinic_status_paid_idx');
        $this->dropIndexSafely('prescriptions', 'prescriptions_record_status_dispense_idx');
        $this->dropIndexSafely('social_likes', 'social_likes_post_user_idx');
        $this->dropIndexSafely('social_comments', 'social_comments_post_created_idx');
        $this->dropIndexSafely('social_posts', 'social_posts_active_created_idx');
        $this->dropIndexSafely('temu_anabuls', 'temu_province_city_incident_idx');
        $this->dropIndexSafely('temu_anabuls', 'temu_status_type_incident_idx');
        $this->dropIndexSafely('peta_anabuls', 'peta_status_province_city_idx');
        $this->dropIndexSafely('peta_anabuls', 'peta_status_ownership_created_idx');
        $this->dropIndexSafely('ktam_cards', 'ktam_cards_verifier_number_idx');
        $this->dropIndexSafely('medical_records', 'medical_records_appointment_deleted_idx');
        $this->dropIndexSafely('medical_records', 'medical_records_vet_deleted_created_idx');
        $this->dropIndexSafely('medical_records', 'medical_records_clinic_status_created_idx');
        $this->dropIndexSafely('medical_records', 'medical_records_cat_deleted_created_idx');
        $this->dropIndexSafely('appointments', 'appointments_clinic_date_status_idx');
        $this->dropIndexSafely('appointments', 'appointments_cat_date_status_idx');
        $this->dropIndexSafely('cats', 'cats_verified_by_at_idx');
        $this->dropIndexSafely('cats', 'cats_wilayah_deleted_idx');
        $this->dropIndexSafely('cats', 'cats_deleted_status_created_idx');
        $this->dropIndexSafely('cats', 'cats_owner_deleted_created_idx');
    }
};
