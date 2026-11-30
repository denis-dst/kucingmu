<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('vet_clients')) {
            Schema::create('vet_clients', function (Blueprint $table) {
                $table->id();
                $table->foreignId('clinic_id')->constrained('vet_clinics')->cascadeOnDelete();
                $table->string('client_code', 40);
                $table->string('name', 150);
                $table->string('phone', 40)->nullable();
                $table->string('email', 150)->nullable();
                $table->text('address')->nullable();
                $table->text('notes')->nullable();
                $table->foreignId('linked_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
                $table->softDeletes();

                $table->unique(['clinic_id', 'client_code']);
                $table->index(['clinic_id', 'name']);
                $table->index(['clinic_id', 'phone']);
            });
        }

        if (!Schema::hasTable('vet_patients')) {
            Schema::create('vet_patients', function (Blueprint $table) {
                $table->id();
                $table->foreignId('clinic_id')->constrained('vet_clinics')->cascadeOnDelete();
                $table->foreignId('vet_client_id')->constrained('vet_clients')->cascadeOnDelete();
                $table->string('patient_code', 40);
                $table->string('name', 150);
                $table->string('species', 40)->default('cat');
                $table->string('breed', 100)->nullable();
                $table->string('gender', 20)->default('unknown');
                $table->date('date_of_birth')->nullable();
                $table->string('age_label', 60)->nullable();
                $table->string('color', 80)->nullable();
                $table->string('photo_path')->nullable();
                $table->text('allergies')->nullable();
                $table->text('vaccine_history')->nullable();
                $table->text('notes')->nullable();
                $table->string('status', 20)->default('alive');
                $table->foreignId('linked_cat_id')->nullable()->constrained('cats')->nullOnDelete();
                $table->timestamps();
                $table->softDeletes();

                $table->unique(['clinic_id', 'patient_code']);
                $table->index(['clinic_id', 'species', 'name']);
            });
        }

        if (!Schema::hasTable('vet_services')) {
            Schema::create('vet_services', function (Blueprint $table) {
                $table->id();
                $table->foreignId('clinic_id')->constrained('vet_clinics')->cascadeOnDelete();
                $table->string('code', 40)->nullable();
                $table->string('name', 150);
                $table->string('category', 40)->default('tindakan');
                $table->decimal('price', 12, 2)->default(0);
                $table->string('unit', 30)->default('tindakan');
                $table->text('description')->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamps();

                $table->index(['clinic_id', 'is_active', 'category']);
            });
        }

        if (!Schema::hasTable('vet_medicines')) {
            Schema::create('vet_medicines', function (Blueprint $table) {
                $table->id();
                $table->foreignId('clinic_id')->constrained('vet_clinics')->cascadeOnDelete();
                $table->foreignId('base_medicine_id')->nullable()->constrained('medicines')->nullOnDelete();
                $table->string('name', 150);
                $table->string('active_ingredient', 150)->nullable();
                $table->string('dosage_form', 50)->default('tablet');
                $table->decimal('concentration_value', 10, 2)->nullable();
                $table->string('concentration_unit', 30)->nullable();
                $table->string('unit', 30)->default('tablet');
                $table->decimal('sell_price', 12, 2)->default(0);
                $table->decimal('compounding_fee', 12, 2)->default(0);
                $table->decimal('stock_qty', 10, 2)->default(0);
                $table->decimal('min_stock', 10, 2)->default(0);
                $table->boolean('track_stock')->default(false);
                $table->boolean('is_active')->default(true);
                $table->text('description')->nullable();
                $table->timestamps();

                $table->index(['clinic_id', 'is_active', 'name']);
            });
        }

        if (!Schema::hasTable('vet_invoices')) {
            Schema::create('vet_invoices', function (Blueprint $table) {
                $table->id();
                $table->foreignId('clinic_id')->constrained('vet_clinics')->cascadeOnDelete();
                $table->string('invoice_number', 50)->unique();
                $table->foreignId('medical_record_id')->nullable()->constrained('medical_records')->nullOnDelete();
                $table->foreignId('vet_client_id')->nullable()->constrained('vet_clients')->nullOnDelete();
                $table->foreignId('vet_patient_id')->nullable()->constrained('vet_patients')->nullOnDelete();
                $table->decimal('subtotal_services', 12, 2)->default(0);
                $table->decimal('subtotal_medicines', 12, 2)->default(0);
                $table->decimal('compounding_fee', 12, 2)->default(0);
                $table->decimal('other_fee', 12, 2)->default(0);
                $table->decimal('discount_amount', 12, 2)->default(0);
                $table->decimal('total_amount', 12, 2)->default(0);
                $table->decimal('paid_amount', 12, 2)->default(0);
                $table->string('payment_method', 30)->nullable();
                $table->string('status', 30)->default('draft');
                $table->timestamp('issued_at')->nullable();
                $table->timestamp('paid_at')->nullable();
                $table->foreignId('processed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->text('notes')->nullable();
                $table->timestamps();

                $table->index(['clinic_id', 'status']);
                $table->index(['clinic_id', 'paid_at']);
            });
        }

        if (!Schema::hasTable('vet_invoice_items')) {
            Schema::create('vet_invoice_items', function (Blueprint $table) {
                $table->id();
                $table->foreignId('vet_invoice_id')->constrained('vet_invoices')->cascadeOnDelete();
                $table->string('item_type', 30)->default('service');
                $table->foreignId('vet_service_id')->nullable()->constrained('vet_services')->nullOnDelete();
                $table->foreignId('vet_medicine_id')->nullable()->constrained('vet_medicines')->nullOnDelete();
                $table->foreignId('prescription_item_id')->nullable()->constrained('prescription_items')->nullOnDelete();
                $table->string('description', 255);
                $table->decimal('qty', 10, 2)->default(1);
                $table->decimal('unit_price', 12, 2)->default(0);
                $table->decimal('subtotal', 12, 2)->default(0);
                $table->text('notes')->nullable();
                $table->timestamps();

                $table->index(['vet_invoice_id', 'item_type']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('vet_invoice_items');
        Schema::dropIfExists('vet_invoices');
        Schema::dropIfExists('vet_medicines');
        Schema::dropIfExists('vet_services');
        Schema::dropIfExists('vet_patients');
        Schema::dropIfExists('vet_clients');
    }
};
