<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE medical_records MODIFY COLUMN cat_id BIGINT UNSIGNED NULL');
            DB::statement('ALTER TABLE appointments MODIFY COLUMN cat_id BIGINT UNSIGNED NULL');
        } else {
            Schema::table('medical_records', function (Blueprint $table) {
                $table->unsignedBigInteger('cat_id')->nullable()->change();
            });
            Schema::table('appointments', function (Blueprint $table) {
                $table->unsignedBigInteger('cat_id')->nullable()->change();
            });
        }

        Schema::table('medical_records', function (Blueprint $table) {
            if (!Schema::hasColumn('medical_records', 'clinic_id')) {
                $table->foreignId('clinic_id')->nullable()->after('id')->constrained('vet_clinics')->nullOnDelete();
            }
            if (!Schema::hasColumn('medical_records', 'vet_client_id')) {
                $table->foreignId('vet_client_id')->nullable()->after('cat_id')->constrained('vet_clients')->nullOnDelete();
            }
            if (!Schema::hasColumn('medical_records', 'vet_patient_id')) {
                $table->foreignId('vet_patient_id')->nullable()->after('vet_client_id')->constrained('vet_patients')->nullOnDelete();
            }
        });

        Schema::table('appointments', function (Blueprint $table) {
            if (!Schema::hasColumn('appointments', 'clinic_id')) {
                $table->foreignId('clinic_id')->nullable()->after('id')->constrained('vet_clinics')->nullOnDelete();
            }
            if (!Schema::hasColumn('appointments', 'vet_patient_id')) {
                $table->foreignId('vet_patient_id')->nullable()->after('cat_id')->constrained('vet_patients')->nullOnDelete();
            }
        });

        Schema::table('medical_record_plans', function (Blueprint $table) {
            if (!Schema::hasColumn('medical_record_plans', 'vet_service_id')) {
                $table->foreignId('vet_service_id')->nullable()->after('medical_record_id')->constrained('vet_services')->nullOnDelete();
            }
            if (!Schema::hasColumn('medical_record_plans', 'fee_amount')) {
                $table->decimal('fee_amount', 12, 2)->nullable()->after('description');
            }
        });

        Schema::table('prescription_items', function (Blueprint $table) {
            if (!Schema::hasColumn('prescription_items', 'vet_medicine_id')) {
                $table->foreignId('vet_medicine_id')->nullable()->after('medicine_id')->constrained('vet_medicines')->nullOnDelete();
            }
            if (!Schema::hasColumn('prescription_items', 'unit_price_snapshot')) {
                $table->decimal('unit_price_snapshot', 12, 2)->nullable()->after('quantity_unit');
            }
        });
    }

    public function down(): void
    {
        Schema::table('prescription_items', function (Blueprint $table) {
            if (Schema::hasColumn('prescription_items', 'vet_medicine_id')) {
                $table->dropForeign(['vet_medicine_id']);
                $table->dropColumn('vet_medicine_id');
            }
            if (Schema::hasColumn('prescription_items', 'unit_price_snapshot')) {
                $table->dropColumn('unit_price_snapshot');
            }
        });

        Schema::table('medical_record_plans', function (Blueprint $table) {
            if (Schema::hasColumn('medical_record_plans', 'vet_service_id')) {
                $table->dropForeign(['vet_service_id']);
                $table->dropColumn('vet_service_id');
            }
            if (Schema::hasColumn('medical_record_plans', 'fee_amount')) {
                $table->dropColumn('fee_amount');
            }
        });

        Schema::table('appointments', function (Blueprint $table) {
            if (Schema::hasColumn('appointments', 'vet_patient_id')) {
                $table->dropForeign(['vet_patient_id']);
                $table->dropColumn('vet_patient_id');
            }
            if (Schema::hasColumn('appointments', 'clinic_id')) {
                $table->dropForeign(['clinic_id']);
                $table->dropColumn('clinic_id');
            }
        });

        Schema::table('medical_records', function (Blueprint $table) {
            if (Schema::hasColumn('medical_records', 'vet_patient_id')) {
                $table->dropForeign(['vet_patient_id']);
                $table->dropColumn('vet_patient_id');
            }
            if (Schema::hasColumn('medical_records', 'vet_client_id')) {
                $table->dropForeign(['vet_client_id']);
                $table->dropColumn('vet_client_id');
            }
            if (Schema::hasColumn('medical_records', 'clinic_id')) {
                $table->dropForeign(['clinic_id']);
                $table->dropColumn('clinic_id');
            }
        });
    }
};
