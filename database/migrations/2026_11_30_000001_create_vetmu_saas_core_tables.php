<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('vet_subscription_plans')) {
            Schema::create('vet_subscription_plans', function (Blueprint $table) {
                $table->id();
                $table->string('code', 50)->unique();
                $table->string('name', 120);
                $table->string('slug', 120)->unique();
                $table->text('description')->nullable();
                $table->boolean('is_trial')->default(false);
                $table->unsignedInteger('duration_days')->default(30);
                $table->decimal('price', 12, 2)->default(0);
                $table->unsignedInteger('max_doctors')->nullable()->default(1);
                $table->unsignedInteger('max_pharmacists')->nullable()->default(1);
                $table->unsignedInteger('max_records_per_month')->nullable();
                $table->json('features')->nullable();
                $table->boolean('is_active')->default(true);
                $table->boolean('is_featured')->default(false);
                $table->unsignedInteger('sort_order')->default(0);
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('vet_clinics')) {
            Schema::create('vet_clinics', function (Blueprint $table) {
                $table->id();
                $table->foreignId('owner_id')->constrained('users')->cascadeOnDelete();
                $table->foreignId('plan_id')->nullable()->constrained('vet_subscription_plans')->nullOnDelete();
                $table->string('clinic_code', 40)->unique();
                $table->string('name', 150);
                $table->string('slug', 160)->unique();
                $table->string('clinic_type', 30)->default('clinic');
                $table->string('phone', 40)->nullable();
                $table->string('email', 150)->nullable();
                $table->text('address')->nullable();
                $table->string('city', 100)->nullable();
                $table->string('sip_number', 100)->nullable();
                $table->string('logo_path')->nullable();
                $table->text('letterhead_notes')->nullable();
                $table->string('subscription_status', 30)->default('trial');
                $table->timestamp('trial_starts_at')->nullable();
                $table->timestamp('trial_ends_at')->nullable();
                $table->timestamp('subscription_starts_at')->nullable();
                $table->timestamp('subscription_ends_at')->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamps();
                $table->softDeletes();

                $table->index(['owner_id', 'subscription_status']);
            });
        }

        if (!Schema::hasTable('vet_clinic_users')) {
            Schema::create('vet_clinic_users', function (Blueprint $table) {
                $table->id();
                $table->foreignId('clinic_id')->constrained('vet_clinics')->cascadeOnDelete();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->string('clinic_role', 30);
                $table->boolean('can_act_as_doctor')->default(false);
                $table->boolean('can_act_as_pharmacist')->default(false);
                $table->string('license_number', 100)->nullable();
                $table->string('specialization', 120)->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamp('joined_at')->nullable();
                $table->timestamps();

                $table->unique(['clinic_id', 'user_id']);
                $table->index(['clinic_id', 'clinic_role', 'is_active']);
            });
        }

        if (!Schema::hasTable('vet_subscription_payments')) {
            Schema::create('vet_subscription_payments', function (Blueprint $table) {
                $table->id();
                $table->foreignId('clinic_id')->constrained('vet_clinics')->cascadeOnDelete();
                $table->foreignId('plan_id')->constrained('vet_subscription_plans')->cascadeOnDelete();
                $table->foreignId('requested_by')->constrained('users')->cascadeOnDelete();
                $table->string('invoice_number', 50)->unique();
                $table->decimal('amount', 12, 2);
                $table->string('payment_channel', 30)->default('manual');
                $table->string('payment_method_label', 100)->nullable();
                $table->string('proof_path')->nullable();
                $table->string('sender_name', 120)->nullable();
                $table->string('sender_bank', 80)->nullable();
                $table->string('gateway_reference', 120)->nullable();
                $table->string('gateway_checkout_url', 500)->nullable();
                $table->json('gateway_payload')->nullable();
                $table->string('status', 30)->default('pending');
                $table->timestamp('paid_at')->nullable();
                $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('verified_at')->nullable();
                $table->text('admin_notes')->nullable();
                $table->timestamps();

                $table->index(['clinic_id', 'status']);
                $table->index(['status', 'payment_channel']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('vet_subscription_payments');
        Schema::dropIfExists('vet_clinic_users');
        Schema::dropIfExists('vet_clinics');
        Schema::dropIfExists('vet_subscription_plans');
    }
};
