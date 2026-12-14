<?php

namespace Tests\Feature;

use App\Models\AppSetting;
use App\Models\Cat;
use App\Models\KtamCard;
use App\Models\MedicalRecord;
use App\Models\Medicine;
use App\Models\Prescription;
use App\Models\User;
use App\Models\VetMu\VetClinic;
use App\Models\VetMu\VetClinicUser;
use App\Models\VetMu\VetInvoice;
use App\Models\VetMu\VetMedicine;
use App\Models\VetMu\VetPatient;
use App\Models\VetMu\VetService;
use App\Models\VetMu\VetSubscriptionPayment;
use App\Models\VetMu\VetSubscriptionPlan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class VetMuSaasTest extends TestCase
{
    use RefreshDatabase;

    public function test_landing_page_and_clinic_registration_activate_7_day_free_trial(): void
    {
        $landing = $this->get('/vetmu');
        $landing->assertStatus(200)
            ->assertSee('VetMu by KucingMu')
            ->assertSee('Free Trial 7 Hari');

        $response = $this->post('/vetmu/register', [
            'name' => 'Drh. Rina Wijaya',
            'email' => 'rina@kliniksehat.test',
            'phone' => '081234567890',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'clinic_name' => 'Klinik Hewan Sehat Sentosa',
            'clinic_type' => 'clinic',
            'clinic_phone' => '0274123456',
            'clinic_city' => 'Kota Yogyakarta',
            'sip_number' => 'SIP-VET-001',
            'owner_acts_as_doctor' => '1',
            'owner_acts_as_pharmacist' => '1',
        ]);

        $response->assertRedirect(route('vetmu.dashboard'));

        $clinic = VetClinic::where('name', 'Klinik Hewan Sehat Sentosa')->first();
        $this->assertNotNull($clinic);
        $this->assertEquals(VetClinic::STATUS_TRIAL, $clinic->subscription_status);
        $this->assertTrue($clinic->hasActiveSubscription());
        $this->assertGreaterThanOrEqual(6, $clinic->daysRemaining());
        $this->assertLessThanOrEqual(7, $clinic->daysRemaining());

        // VetMu clinic owner cannot access internal KucingMu doctor/pharmacy routes
        $this->get('/dokter/medical-records')->assertStatus(403);
        $this->get('/farmasi/prescriptions')->assertStatus(403);
    }

    public function test_superadmin_can_configure_plans_and_enforce_team_quotas_and_owner_only_billing(): void
    {
        VetSubscriptionPlan::ensureDefaultPlans();
        $superadmin = User::factory()->create(['role' => 'superadmin', 'roles' => ['superadmin', 'admin', 'member']]);
        $trialPlan = VetSubscriptionPlan::where('code', 'free-trial-7d')->firstOrFail();

        // Superadmin adjusts Free Trial quota to 1 doctor and 1 pharmacist
        $this->actingAs($superadmin)->put(route('admin.vetmu.plans.update', $trialPlan), [
            'name' => 'Free Trial 7 Hari',
            'duration_days' => 7,
            'price' => 0,
            'max_doctors' => 1,
            'max_pharmacists' => 1,
            'is_trial' => 1,
            'is_active' => 1,
            'features' => [
                'allow_team_management' => 1,
                'allow_service_pricing' => 1,
                'allow_medicine_inventory' => 1,
                'allow_billing_invoice' => 1,
                'allow_prescription_copy_racikan' => 1,
                'allow_ktakumu_linking' => 0,
            ],
        ])->assertRedirect(route('admin.vetmu.plans'));

        // Register clinic where owner does NOT act as doctor/pharmacist so slots stay open
        $owner = User::factory()->create(['role' => 'member', 'roles' => ['member']]);
        $this->actingAs($owner)->post('/vetmu/register', [
            'clinic_name' => 'Praktik Nusantara',
            'clinic_type' => 'clinic',
            'clinic_phone' => '0811111111',
            'clinic_city' => 'Kabupaten Sleman',
            'owner_acts_as_doctor' => '0',
            'owner_acts_as_pharmacist' => '0',
        ])->assertRedirect(route('vetmu.dashboard'));

        // Owner registers 1 doctor (succeeds)
        $this->post(route('vetmu.team.store'), [
            'clinic_role' => 'dokter',
            'name' => 'Drh. Budi',
            'email' => 'budi@vet.test',
            'password' => 'password123',
        ])->assertRedirect(route('vetmu.team.index'));

        // Second doctor exceeds quota (blocked)
        $this->post(route('vetmu.team.store'), [
            'clinic_role' => 'dokter',
            'name' => 'Drh. Sari',
            'email' => 'sari@vet.test',
            'password' => 'password123',
        ])->assertSessionHas('error');

        // Doctor cannot access Owner-only billing, services, or team routes
        $doctorUser = User::where('email', 'budi@vet.test')->firstOrFail();
        $this->actingAs($doctorUser)
            ->get(route('vetmu.billing.index'))
            ->assertStatus(403);
        $this->actingAs($doctorUser)
            ->get(route('vetmu.services.index'))
            ->assertStatus(403);
        $this->actingAs($doctorUser)
            ->get(route('vetmu.team.index'))
            ->assertStatus(403);
    }

    public function test_walkin_multispecies_soap_pharmacy_stock_and_owner_billing_flow(): void
    {
        VetSubscriptionPlan::ensureDefaultPlans();
        $owner = User::factory()->create(['role' => 'member', 'roles' => ['member']]);

        $this->actingAs($owner)->post('/vetmu/register', [
            'clinic_name' => 'Klinik Sahabat Satwa',
            'clinic_type' => 'independent_vet',
            'clinic_phone' => '081999888777',
            'clinic_city' => 'Kota Bandung',
            'owner_acts_as_doctor' => '1',
            'owner_acts_as_pharmacist' => '1',
        ])->assertRedirect(route('vetmu.dashboard'));

        $clinic = VetClinic::where('name', 'Klinik Sahabat Satwa')->firstOrFail();

        // Owner sets up service tariff & clinic medicine with price + compounding fee + stock
        $this->post(route('vetmu.services.store'), [
            'name' => 'Konsultasi & Pemeriksaan Fisik',
            'category' => 'konsultasi',
            'price' => 100000,
            'unit' => 'kunjungan',
        ])->assertRedirect(route('vetmu.services.index'));

        $this->post(route('vetmu.medicines.store'), [
            'name' => 'Amoxicillin Vet 250mg',
            'dosage_form' => 'tablet',
            'unit' => 'tablet',
            'sell_price' => 5000,
            'compounding_fee' => 10000,
            'stock_qty' => 20,
            'min_stock' => 5,
            'track_stock' => '1',
        ])->assertRedirect(route('vetmu.medicines.index'));

        $service = VetService::where('clinic_id', $clinic->id)->firstOrFail();
        $medicine = VetMedicine::where('clinic_id', $clinic->id)->firstOrFail();

        // Start walk-in SOAP for a 28.5 kg Dog (non-cat, no KTAKuMu required)
        $this->post(route('vetmu.medical-records.store'), [
            'patient_mode' => 'quick_new',
            'client_name' => 'Pak Hendra',
            'client_phone' => '081222333444',
            'patient_name' => 'Bruno',
            'species' => 'dog',
            'breed' => 'Golden Retriever',
            'gender' => 'male',
            'service_type' => 'clinic',
            'chief_complaint' => 'Batuk dan lesu sejak 2 hari',
        ])->assertRedirect();

        $record = MedicalRecord::forClinic($clinic->id)->firstOrFail();
        $this->assertNull($record->cat_id);
        $this->assertNotNull($record->vet_patient_id);

        // Step 1-3 SOAP
        $this->post(route('vetmu.medical-records.save-step', [$record, 'subjective']), [
            'member_complaint' => 'Batuk dan lesu sejak 2 hari',
            'symptom_onset' => '2 hari lalu',
        ])->assertRedirect();

        $this->post(route('vetmu.medical-records.save-step', [$record, 'objective']), [
            'weight' => 28.5,
            'temperature' => 38.9,
            'general_condition' => 'Sakit Sedang',
        ])->assertRedirect();

        $this->post(route('vetmu.medical-records.save-step', [$record, 'assessment']), [
            'primary_diagnosis' => 'Kennel Cough',
            'primary_certainty' => 'provisional',
            'primary_severity' => 'moderate',
        ])->assertRedirect();

        // Step 4: Add prescription item from clinic medicine + Racikan + save Plan with service selected
        $this->post(route('vetmu.medical-records.prescription.add', $record), [
            'is_racikan' => '0',
            'vet_medicine_id' => $medicine->id,
            'medicine_name' => $medicine->name,
            'dosage_form' => 'tablet',
            'dose_value' => 1,
            'dose_unit' => 'tablet',
            'dose_basis' => 'fixed',
            'administration_route' => 'oral',
            'frequency_value' => '2x sehari',
            'duration_value' => '5 hari',
            'quantity_value' => 6,
            'quantity_unit' => 'tablet',
            'usage_instructions' => 'Sesudah makan',
        ])->assertRedirect();

        $this->post(route('vetmu.medical-records.save-step', [$record, 'plan']), [
            'service_ids_submitted' => '1',
            'service_ids' => [$service->id],
            'treatment_notes' => 'Observasi saluran napas',
            'home_care_instruction' => 'Istirahat cukup',
            'warning_signs' => 'Sesak napas segera kembali',
        ])->assertRedirect();

        // Step 5: Finalize
        $this->post(route('vetmu.medical-records.finalize', $record))
            ->assertRedirect(route('vetmu.medical-records.show', $record));

        $record->refresh();
        $this->assertEquals(MedicalRecord::STATUS_COMPLETED, $record->status);

        // Invoice synced with 100,000 service + (6 * 5,000 = 30,000) medicine = 130,000
        $invoice = VetInvoice::where('medical_record_id', $record->id)->firstOrFail();
        $this->assertEquals(130000.0, (float) $invoice->total_amount);

        // Billing page shows service, prescribed medicine, and whole-integer Qty
        $this->get(route('vetmu.billing.show', $invoice))
            ->assertStatus(200)
            ->assertSee($service->name)
            ->assertSee($medicine->name)
            ->assertDontSee('6.00');

        // Cashier-first workflow: Pharmacy dispense is blocked before Cashier payment
        $rx = Prescription::where('medical_record_id', $record->id)->firstOrFail();
        $this->assertEquals('issued', $rx->status);
        $this->post(route('vetmu.farmasi.prescriptions.dispense', $rx), [
            'dispense_notes' => 'Coba serahkan sebelum bayar',
        ])->assertRedirect(route('vetmu.farmasi.prescriptions.show', $rx))
            ->assertSessionHas('error');
        $rx->refresh();
        $medicine->refresh();
        $this->assertEquals('issued', $rx->status);
        $this->assertEquals(20.0, (float) $medicine->stock_qty);

        // Owner marks invoice paid at Cashier first
        $this->post(route('vetmu.billing.pay', $invoice), [
            'payment_method' => 'qris',
            'paid_amount' => 130000,
        ])->assertRedirect(route('vetmu.billing.show', $invoice));

        $invoice->refresh();
        $this->assertTrue($invoice->isPaid());

        $this->get(route('vetmu.billing.receipt', $invoice))
            ->assertStatus(200);

        // Pharmacy can now dispense prescription & stock decreases from 20 to 14
        $this->post(route('vetmu.farmasi.prescriptions.dispense', $rx), [
            'dispense_notes' => 'Diserahkan lengkap setelah lunas',
        ])->assertRedirect(route('vetmu.farmasi.prescriptions.index'))
            ->assertSessionHas('success');

        $rx->refresh();
        $medicine->refresh();
        $this->assertEquals('dispensed', $rx->status);
        $this->assertEquals(14.0, (float) $medicine->stock_qty);
    }

    public function test_tenant_isolation_and_internal_kucingmu_isolation(): void
    {
        VetSubscriptionPlan::ensureDefaultPlans();
        $ownerA = User::factory()->create(['role' => 'member', 'roles' => ['member']]);
        $ownerB = User::factory()->create(['role' => 'member', 'roles' => ['member']]);

        $this->actingAs($ownerA)->post('/vetmu/register', [
            'clinic_name' => 'Klinik Alpha',
            'clinic_type' => 'clinic',
            'clinic_phone' => '081000111',
            'clinic_city' => 'Kota Administrasi Jakarta Pusat',
        ]);
        $clinicA = VetClinic::where('name', 'Klinik Alpha')->firstOrFail();
        $this->post(route('vetmu.patients.store'), [
            'client_mode' => 'new',
            'client_name' => 'Ibu Ani',
            'patient_name' => 'Milo',
            'species' => 'cat',
            'gender' => 'male',
        ]);
        $patientA = VetPatient::where('clinic_id', $clinicA->id)->firstOrFail();

        $this->actingAs($ownerB)->post('/vetmu/register', [
            'clinic_name' => 'Klinik Beta',
            'clinic_type' => 'clinic',
            'clinic_phone' => '082000222',
            'clinic_city' => 'Kota Surabaya',
        ]);

        // Owner B cannot view Clinic A's patient
        $this->actingAs($ownerB)->get(route('vetmu.patients.show', $patientA))
            ->assertStatus(403);

        // Internal KucingMu doctor does not see VetMu clinic records
        $internalDoctor = User::factory()->create(['role' => 'dokter', 'roles' => ['dokter', 'member']]);
        $this->actingAs($internalDoctor)->get('/dokter/medical-records')
            ->assertStatus(200)
            ->assertDontSee('Klinik Alpha');
    }

    public function test_expired_readonly_manual_upgrade_ktakumu_bundling_and_xendit_webhook(): void
    {
        Storage::fake('public');
        VetSubscriptionPlan::ensureDefaultPlans();

        $superadmin = User::factory()->create(['role' => 'superadmin', 'roles' => ['superadmin', 'admin', 'member']]);
        $owner = User::factory()->create(['role' => 'member', 'roles' => ['member']]);
        $memberOwner = User::factory()->create(['role' => 'member', 'roles' => ['member']]);

        $cat = Cat::create([
            'user_id' => $memberOwner->id,
            'name' => 'Cimoy',
            'breed' => 'Domestik',
            'gender' => 'female',
            'date_of_birth' => now()->subYear(),
            'unique_code' => 'KTA-2026-0099',
        ]);
        KtamCard::create([
            'cat_id' => $cat->id,
            'ktam_number' => 'KTA-2026-0099',
            'qr_code_payload' => 'https://kucingmu.test/verify/KTA-2026-0099',
            'issue_date' => now()->toDateString(),
            'verified_by' => $superadmin->id,
        ]);

        $this->actingAs($owner)->post('/vetmu/register', [
            'clinic_name' => 'Klinik Harapan',
            'clinic_type' => 'clinic',
            'clinic_phone' => '081555666',
            'clinic_city' => 'Kota Semarang',
        ]);
        $clinic = VetClinic::where('name', 'Klinik Harapan')->firstOrFail();

        $this->post(route('vetmu.patients.store'), [
            'client_mode' => 'new',
            'client_name' => 'Pemilik Cimoy',
            'patient_name' => 'Cimoy',
            'species' => 'cat',
            'gender' => 'female',
        ]);
        $patient = VetPatient::where('clinic_id', $clinic->id)->firstOrFail();

        // Free trial has allow_ktakumu_linking = false
        $this->post(route('vetmu.patients.link-ktakumu', $patient), [
            'ktakumu_code' => 'KTA-2026-0099',
        ])->assertRedirect(route('vetmu.subscription.index'));

        // Simulate expired trial -> Read-Only blocks patient creation
        $clinic->update(['trial_ends_at' => now()->subDay()]);
        $this->post(route('vetmu.patients.store'), [
            'client_mode' => 'new',
            'client_name' => 'Test',
            'patient_name' => 'Test',
            'species' => 'cat',
            'gender' => 'male',
        ])->assertRedirect(route('vetmu.subscription.index'));

        // Owner submits manual payment for Premium
        $premiumPlan = VetSubscriptionPlan::where('code', 'premium-monthly')->firstOrFail();
        $this->post(route('vetmu.subscription.checkout'), [
            'plan_id' => $premiumPlan->id,
            'payment_channel' => 'manual',
            'sender_name' => 'Klinik Harapan',
            'sender_bank' => 'BCA',
            'proof' => UploadedFile::fake()->image('bukti.jpg'),
        ])->assertRedirect(route('vetmu.subscription.index'));

        $payment = VetSubscriptionPayment::where('clinic_id', $clinic->id)->firstOrFail();
        $this->assertEquals(VetSubscriptionPayment::STATUS_WAITING_VERIFICATION, $payment->status);

        // Superadmin approves manual payment -> clinic becomes Premium Active
        $this->actingAs($superadmin)
            ->post(route('admin.vetmu.payments.approve', $payment))
            ->assertRedirect();

        $clinic->refresh();
        $this->assertTrue($clinic->isPremium());
        $this->assertTrue($clinic->hasFeature('allow_ktakumu_linking'));

        // Now Premium KTAKuMu linking works!
        $this->actingAs($owner)->post(route('vetmu.patients.link-ktakumu', $patient), [
            'ktakumu_code' => 'KTA-2026-0099',
        ])->assertRedirect(route('vetmu.patients.show', $patient));

        $patient->refresh();
        $this->assertEquals($cat->id, $patient->linked_cat_id);

        // Prepared Xendit webhook test
        AppSetting::updateOrCreate(
            ['key' => 'vetmu_xendit_callback_token'],
            ['value' => 'secret-token-123', 'label' => 'Token', 'type' => 'text']
        );
        AppSetting::clearCache();

        $xenditPayment = VetSubscriptionPayment::create([
            'clinic_id' => $clinic->id,
            'plan_id' => $premiumPlan->id,
            'requested_by' => $owner->id,
            'invoice_number' => VetSubscriptionPayment::generateInvoiceNumber(),
            'amount' => $premiumPlan->price,
            'payment_channel' => VetSubscriptionPayment::CHANNEL_XENDIT,
            'status' => VetSubscriptionPayment::STATUS_PENDING,
        ]);

        $this->postJson(route('vetmu.webhook.xendit'), [
            'id' => 'xen_inv_123',
            'external_id' => $xenditPayment->invoice_number,
            'status' => 'PAID',
        ], ['x-callback-token' => 'secret-token-123'])->assertStatus(200);

        $xenditPayment->refresh();
        $this->assertEquals(VetSubscriptionPayment::STATUS_PAID, $xenditPayment->status);
    }

    public function test_all_vetmu_and_superadmin_pages_render_http_200(): void
    {
        VetSubscriptionPlan::ensureDefaultPlans();
        $superadmin = User::factory()->create(['role' => 'superadmin', 'roles' => ['superadmin', 'admin', 'member']]);
        $owner = User::factory()->create(['role' => 'member', 'roles' => ['member']]);

        $this->actingAs($superadmin)->get(route('admin.vetmu.index'))->assertStatus(200);
        $this->actingAs($superadmin)->get(route('admin.vetmu.plans'))->assertStatus(200);
        $this->actingAs($superadmin)->get(route('admin.vetmu.payments'))->assertStatus(200);
        $this->actingAs($superadmin)->get(route('admin.vetmu.settings'))->assertStatus(200);

        $this->get(route('vetmu.landing'))->assertStatus(200);
        $this->get(route('vetmu.register'))
            ->assertStatus(200)
            ->assertSee('Kabupaten Sleman')
            ->assertSee('Kota Yogyakarta');
        $this->get(route('vetmu.login'))->assertStatus(200);

        // Reject invalid city outside official IndonesiaWilayahService dataset
        $this->actingAs($owner)->post('/vetmu/register', [
            'clinic_name' => 'Klinik Ceria',
            'clinic_type' => 'clinic',
            'clinic_phone' => '081333444555',
            'clinic_city' => 'Kota Fiktif Tidak Terdaftar',
        ])->assertSessionHasErrors('clinic_city');

        $this->actingAs($owner)->post('/vetmu/register', [
            'clinic_name' => 'Klinik Ceria',
            'clinic_type' => 'clinic',
            'clinic_phone' => '081333444555',
            'clinic_city' => 'Kota Malang',
        ]);

        // Upgrade to Premium so every feature route is accessible
        $clinic = VetClinic::where('name', 'Klinik Ceria')->firstOrFail();
        $premium = VetSubscriptionPlan::where('code', 'premium-monthly')->firstOrFail();
        $clinic->update([
            'plan_id' => $premium->id,
            'subscription_status' => VetClinic::STATUS_ACTIVE,
            'subscription_ends_at' => now()->addDays(30),
        ]);

        $this->actingAs($owner)->get(route('vetmu.dashboard'))->assertStatus(200);
        $this->get(route('vetmu.patients.index'))->assertStatus(200);
        $this->get(route('vetmu.patients.create'))->assertStatus(200);
        $this->get(route('vetmu.medical-records.index'))->assertStatus(200);
        $this->get(route('vetmu.medical-records.create'))->assertStatus(200);
        $this->get(route('vetmu.farmasi.prescriptions.index'))->assertStatus(200);
        $this->get(route('vetmu.billing.index'))->assertStatus(200);
        $this->get(route('vetmu.services.index'))->assertStatus(200);
        $this->get(route('vetmu.medicines.index'))->assertStatus(200);
        $this->get(route('vetmu.team.index'))->assertStatus(200);
        $this->get(route('vetmu.reports.index'))->assertStatus(200);
        $this->get(route('vetmu.subscription.index'))->assertStatus(200);
        $this->get(route('vetmu.settings'))->assertStatus(200);

        // Also render detail, SOAP stepper, print, pharmacy show, and billing show views
        $this->post(route('vetmu.patients.store'), [
            'client_mode' => 'new',
            'client_name' => 'Pemilik Test',
            'patient_name' => 'Kiki',
            'species' => 'rabbit',
            'gender' => 'female',
        ]);
        $patient = VetPatient::where('clinic_id', $clinic->id)->firstOrFail();
        $this->get(route('vetmu.patients.show', $patient))->assertStatus(200);

        $this->post(route('vetmu.medical-records.store'), [
            'patient_mode' => 'existing',
            'vet_patient_id' => $patient->id,
            'service_type' => 'clinic',
            'chief_complaint' => 'Pemeriksaan rutin',
        ]);
        $record = MedicalRecord::forClinic($clinic->id)->firstOrFail();
        $this->get(route('vetmu.medical-records.examine', $record))->assertStatus(200);
        $this->get(route('vetmu.medical-records.show', $record))->assertStatus(200);
        $this->get(route('vetmu.medical-records.print', $record))->assertStatus(200);

        $invoice = app(\App\Services\VetMu\ClinicBillingService::class)->syncFromMedicalRecord($record);
        $this->get(route('vetmu.billing.show', $invoice))->assertStatus(200);
    }

    public function test_clinic_owner_can_import_base_medicine_without_explicit_unit(): void
    {
        VetSubscriptionPlan::ensureDefaultPlans();
        $owner = User::factory()->create(['role' => 'member', 'roles' => ['member']]);

        $this->actingAs($owner)->post('/vetmu/register', [
            'clinic_name' => 'Klinik Obat Test',
            'clinic_type' => 'clinic',
            'clinic_phone' => '081444555666',
            'clinic_city' => 'Kota Surabaya',
        ])->assertRedirect(route('vetmu.dashboard'));

        $clinic = VetClinic::where('name', 'Klinik Obat Test')->firstOrFail();

        $baseSirup = Medicine::create([
            'name' => 'Amoxicillin Sirup Referensi',
            'active_ingredient' => 'Amoxicillin',
            'dosage_form' => 'sirup',
            'concentration_value' => 125,
            'concentration_unit' => 'mg/5ml',
            'is_active' => true,
        ]);

        $baseTablet = Medicine::create([
            'name' => 'Meloxicam Tablet Referensi',
            'active_ingredient' => 'Meloxicam',
            'dosage_form' => 'tablet',
            'is_active' => true,
        ]);

        // Form submission without 'unit' key must default cleanly to dosage_form
        $this->actingAs($owner)->post('/vetmu/app/medicines/import', [
            'base_medicine_id' => $baseSirup->id,
            'sell_price' => 35000,
            'compounding_fee' => 5000,
        ])->assertRedirect(route('vetmu.medicines.index'))
            ->assertSessionHas('success');

        $importedSirup = VetMedicine::where('clinic_id', $clinic->id)
            ->where('base_medicine_id', $baseSirup->id)
            ->firstOrFail();
        $this->assertSame('sirup', $importedSirup->unit);
        $this->assertEquals(35000, (float) $importedSirup->sell_price);

        // Form submission with explicit 'unit' key overrides dosage_form
        $this->actingAs($owner)->post('/vetmu/app/medicines/import', [
            'base_medicine_id' => $baseTablet->id,
            'sell_price' => 12000,
            'compounding_fee' => 2500,
            'unit' => 'strip',
        ])->assertRedirect(route('vetmu.medicines.index'))
            ->assertSessionHas('success');

        $importedTablet = VetMedicine::where('clinic_id', $clinic->id)
            ->where('base_medicine_id', $baseTablet->id)
            ->firstOrFail();
        $this->assertSame('strip', $importedTablet->unit);

        // Direct GET access redirects cleanly instead of 405 Method Not Allowed
        $this->actingAs($owner)->get('/vetmu/app/medicines/import')
            ->assertRedirect(route('vetmu.medicines.index'));
    }

    public function test_examine_step4_sources_medicines_strictly_from_clinic_medicines_catalog(): void
    {
        VetSubscriptionPlan::ensureDefaultPlans();
        $owner = User::factory()->create(['role' => 'member', 'roles' => ['member']]);
        $otherOwner = User::factory()->create(['role' => 'member', 'roles' => ['member']]);

        $this->actingAs($otherOwner)->post('/vetmu/register', [
            'clinic_name' => 'Klinik Sebelah',
            'clinic_type' => 'clinic',
            'clinic_phone' => '081999888777',
            'clinic_city' => 'Kota Bandung',
        ]);
        $otherClinic = VetClinic::where('name', 'Klinik Sebelah')->firstOrFail();
        $otherMed = VetMedicine::create([
            'clinic_id' => $otherClinic->id,
            'name' => 'Obat Klinik Sebelah',
            'dosage_form' => 'tablet',
            'unit' => 'tablet',
            'sell_price' => 99000,
            'is_active' => true,
        ]);

        $this->actingAs($owner)->post('/vetmu/register', [
            'clinic_name' => 'Klinik Resep Utama',
            'clinic_type' => 'clinic',
            'clinic_phone' => '081777666555',
            'clinic_city' => 'Kota Yogyakarta',
        ])->assertRedirect(route('vetmu.dashboard'));

        $clinic = VetClinic::where('name', 'Klinik Resep Utama')->firstOrFail();

        Medicine::create([
            'name' => 'Global Reference Unimported Med',
            'active_ingredient' => 'RefX',
            'dosage_form' => 'tablet',
            'is_active' => true,
        ]);

        $clinicMed = VetMedicine::create([
            'clinic_id' => $clinic->id,
            'name' => 'Obat Klinik Sendiri Sirup',
            'active_ingredient' => 'Cefadroxil',
            'dosage_form' => 'sirup',
            'unit' => 'botol',
            'sell_price' => 42000,
            'compounding_fee' => 5000,
            'stock_qty' => 15,
            'track_stock' => true,
            'is_active' => true,
        ]);

        $this->actingAs($owner)->post(route('vetmu.patients.store'), [
            'client_mode' => 'new',
            'client_name' => 'Budi',
            'patient_name' => 'Neko',
            'species' => 'cat',
            'gender' => 'male',
        ]);
        $patient = VetPatient::where('clinic_id', $clinic->id)->firstOrFail();

        $this->post(route('vetmu.medical-records.store'), [
            'patient_mode' => 'existing',
            'vet_patient_id' => $patient->id,
            'service_type' => 'clinic',
            'chief_complaint' => 'Batuk ringan',
        ]);
        $record = MedicalRecord::forClinic($clinic->id)->firstOrFail();

        // Step 4 HTML must include clinic's /vetmu/app/medicines item and exclude unimported global reference meds
        $this->actingAs($owner)
            ->get(route('vetmu.medical-records.examine', ['record' => $record->id, 'step' => 4]))
            ->assertStatus(200)
            ->assertSee('Obat Klinik Sendiri Sirup')
            ->assertDontSee('Global Reference Unimported Med')
            ->assertDontSee('Obat Klinik Sebelah');

        // Reject regular prescription without clinic vet_medicine_id
        $this->post(route('vetmu.medical-records.prescription.add', $record), [
            'is_racikan' => '0',
            'medicine_name' => 'Random Free Text',
            'dosage_form' => 'tablet',
            'dose_value' => 1,
            'dose_unit' => 'tablet',
            'dose_basis' => 'fixed',
            'administration_route' => 'oral',
            'frequency_value' => '2x sehari',
            'duration_value' => '5 hari',
            'usage_instructions' => 'Sesudah makan',
        ])->assertSessionHasErrors('vet_medicine_id');

        // Reject cross-clinic vet_medicine_id injection
        $this->post(route('vetmu.medical-records.prescription.add', $record), [
            'is_racikan' => '0',
            'vet_medicine_id' => $otherMed->id,
            'medicine_name' => $otherMed->name,
            'dosage_form' => 'tablet',
            'dose_value' => 1,
            'dose_unit' => 'tablet',
            'dose_basis' => 'fixed',
            'administration_route' => 'oral',
            'frequency_value' => '2x sehari',
            'duration_value' => '5 hari',
            'usage_instructions' => 'Sesudah makan',
        ])->assertStatus(403);

        // Accept prescription sourced from clinic's /vetmu/app/medicines
        $this->post(route('vetmu.medical-records.prescription.add', $record), [
            'is_racikan' => '0',
            'vet_medicine_id' => $clinicMed->id,
            'medicine_name' => $clinicMed->name,
            'dosage_form' => $clinicMed->dosage_form,
            'dose_value' => 1,
            'dose_unit' => $clinicMed->unit,
            'dose_basis' => 'fixed',
            'administration_route' => 'oral',
            'frequency_value' => '2x sehari',
            'duration_value' => '5 hari',
            'quantity_value' => 2,
            'quantity_unit' => $clinicMed->unit,
            'usage_instructions' => 'Kocok dahulu',
        ])->assertRedirect();

        $item = $record->prescriptions()->with('items')->firstOrFail()->items->firstOrFail();
        $this->assertEquals($clinicMed->id, $item->vet_medicine_id);
        $this->assertSame('Obat Klinik Sendiri Sirup', $item->medicine_name_snapshot);
        $this->assertEquals(42000, (float) $item->unit_price_snapshot);

        $this->get(route('vetmu.medical-records.examine', ['record' => $record->id, 'step' => 4]))
            ->assertStatus(200)
            ->assertSee('Rp 42.000 / botol');
    }

    public function test_sync_services_and_billing_integer_qty_preserve_manual_items(): void
    {
        VetSubscriptionPlan::ensureDefaultPlans();
        $owner = User::factory()->create(['role' => 'member', 'roles' => ['member']]);

        $this->actingAs($owner)->post('/vetmu/register', [
            'clinic_name' => 'Klinik Billing Solid',
            'clinic_type' => 'clinic',
            'clinic_phone' => '081222333444',
            'clinic_city' => 'Kota Medan',
        ])->assertRedirect(route('vetmu.dashboard'));

        $clinic = VetClinic::where('name', 'Klinik Billing Solid')->firstOrFail();

        $service = VetService::create([
            'clinic_id' => $clinic->id,
            'code' => 'SRV-T1',
            'name' => 'Konsultasi Umum',
            'category' => 'konsultasi',
            'price' => 75000,
            'unit' => 'kunjungan',
            'is_active' => true,
        ]);

        $med = VetMedicine::create([
            'clinic_id' => $clinic->id,
            'name' => 'Salep Kulit Klinik',
            'dosage_form' => 'salep',
            'unit' => 'tube',
            'sell_price' => 30000,
            'is_active' => true,
        ]);

        $this->actingAs($owner)->post(route('vetmu.patients.store'), [
            'client_mode' => 'new',
            'client_name' => 'Siti',
            'patient_name' => 'Mochi',
            'species' => 'cat',
            'gender' => 'female',
        ]);
        $patient = VetPatient::where('clinic_id', $clinic->id)->firstOrFail();

        $this->post(route('vetmu.medical-records.store'), [
            'patient_mode' => 'existing',
            'vet_patient_id' => $patient->id,
            'service_type' => 'clinic',
            'chief_complaint' => 'Gatal kulit',
        ]);
        $record = MedicalRecord::forClinic($clinic->id)->firstOrFail();

        // Instant sync-services saves service plan & syncs draft invoice immediately
        $this->actingAs($owner)->postJson(route('vetmu.medical-records.sync-services', $record), [
            'service_ids' => [$service->id],
        ])->assertStatus(200)
            ->assertJson(['status' => 'success', 'count' => 1]);

        $invoice = VetInvoice::where('medical_record_id', $record->id)->firstOrFail();
        $this->assertEquals(75000.0, (float) $invoice->subtotal_services);

        // Reject decimal qty on billing item creation
        $this->post(route('vetmu.billing.items.store', $invoice), [
            'item_type' => 'medicine',
            'vet_medicine_id' => $med->id,
            'description' => $med->name,
            'qty' => 1.5,
            'unit_price' => 30000,
        ])->assertSessionHasErrors('qty');

        // Accept integer qty manual item from Cashier & ensure it survives subsequent SOAP resync
        $this->post(route('vetmu.billing.items.store', $invoice), [
            'item_type' => 'medicine',
            'vet_medicine_id' => $med->id,
            'description' => $med->name,
            'qty' => 2,
            'unit_price' => 30000,
        ])->assertRedirect(route('vetmu.billing.show', $invoice));

        $this->get(route('vetmu.billing.show', $invoice))
            ->assertStatus(200)
            ->assertSee('Konsultasi Umum')
            ->assertSee('Salep Kulit Klinik');

        $invoice->refresh();
        $this->assertEquals(135000.0, (float) $invoice->total_amount);
        $this->assertSame(2, $invoice->items()->where('description', 'Salep Kulit Klinik')->firstOrFail()->qty);

        // Upload clinic logo via /vetmu/app/settings and verify receipt embeds logo in top-right header
        Storage::fake('public');
        $this->actingAs($owner)->put(route('vetmu.settings.update'), [
            'name' => $clinic->name,
            'clinic_type' => $clinic->clinic_type,
            'phone' => $clinic->phone,
            'city' => $clinic->city,
            'logo' => UploadedFile::fake()->image('clinic-logo.png', 120, 60),
        ])->assertRedirect(route('vetmu.settings'));

        $clinic->refresh();
        $this->assertNotNull($clinic->logo_path);
        $this->assertStringStartsWith('data:image/', (string) $clinic->logo_data_uri);

        $receiptHtml = view('pdf.vetmu_receipt', compact('clinic', 'invoice'))->render();
        $this->assertStringContainsString('text-align:right', $receiptHtml);
        $this->assertStringContainsString((string) $clinic->logo_data_uri, $receiptHtml);

        $this->get(route('vetmu.billing.receipt', $invoice))
            ->assertStatus(200);

        // Print sheet on /vetmu/app/medical-records/{id}/print also displays clinic name and uploaded logo
        $this->get(route('vetmu.medical-records.print', $record))
            ->assertStatus(200)
            ->assertSee($clinic->name)
            ->assertSee((string) $clinic->logo_data_uri);
    }

    public function test_superadmin_can_configure_vetmu_and_plans_from_settings_page(): void
    {
        VetSubscriptionPlan::ensureDefaultPlans();
        $superadmin = User::factory()->create(['role' => 'superadmin', 'roles' => ['superadmin', 'admin', 'member']]);
        $admin = User::factory()->create(['role' => 'admin', 'roles' => ['admin', 'member']]);

        // Regular admin accesses /settings without seeing Superadmin-only VetMu tabs
        $this->actingAs($admin)->get(route('admin.settings'))
            ->assertStatus(200)
            ->assertSee('Tampilkan Fitur VetMu SaaS')
            ->assertDontSee('VetMu SaaS &amp; Pembayaran', false);

        // Superadmin accesses /settings and sees VetMu settings & plan tabs
        $this->actingAs($superadmin)->get(route('admin.settings'))
            ->assertStatus(200)
            ->assertSee('VetMu SaaS')
            ->assertSee('Paket VetMu')
            ->assertSee('Free Trial 7 Hari')
            ->assertSee('Rekening Transfer Bank Manual');

        // Superadmin updates VetMu payment + registration settings from /settings
        $this->actingAs($superadmin)->put(route('admin.settings.update'), [
            'active_tab' => 'vetmu',
            'settings' => [
                'vetmu_registration_enabled' => '0',
                'vetmu_manual_bank_name' => 'Bank Mandiri Syariah Test',
                'vetmu_manual_account_number' => '7001234567',
                'vetmu_manual_account_holder' => 'PT KucingMu Indonesia',
                'vetmu_manual_qris_note' => 'Cantumkan kode klinik',
                'vetmu_xendit_enabled' => '0',
                'vetmu_xendit_mode' => 'sandbox',
                'vetmu_xendit_secret_key' => '',
                'vetmu_xendit_callback_token' => '',
            ],
        ])->assertRedirect(route('admin.settings', ['tab' => 'vetmu']));

        $this->assertSame('Bank Mandiri Syariah Test', AppSetting::get('vetmu_manual_bank_name'));
        $this->get(route('vetmu.register'))->assertRedirect(route('vetmu.landing'));

        // Re-enable registration
        $this->actingAs($superadmin)->put(route('admin.settings.update'), [
            'active_tab' => 'vetmu',
            'settings' => ['vetmu_registration_enabled' => '1'],
        ])->assertRedirect(route('admin.settings', ['tab' => 'vetmu']));
        $this->get(route('vetmu.register'))->assertStatus(200);

        // Superadmin updates a VetMu plan from /settings tab and stays on /settings?tab=vetmu_plans
        $trialPlan = VetSubscriptionPlan::where('code', 'free-trial-7d')->firstOrFail();
        $this->actingAs($superadmin)->put(route('admin.vetmu.plans.update', $trialPlan), [
            'return_to' => 'settings',
            'name' => 'Free Trial 14 Hari Promo',
            'price' => 0,
            'duration_days' => 14,
            'max_doctors' => 2,
            'max_pharmacists' => 2,
            'is_trial' => '1',
            'is_active' => '1',
            'features' => [
                'allow_team_management' => '1',
                'allow_service_pricing' => '1',
                'allow_medicine_inventory' => '1',
                'allow_billing_invoice' => '1',
            ],
        ])->assertRedirect(route('admin.settings', ['tab' => 'vetmu_plans']));

        $trialPlan->refresh();
        $this->assertSame('Free Trial 14 Hari Promo', $trialPlan->name);
        $this->assertEquals(14, $trialPlan->duration_days);
        $this->assertEquals(2, $trialPlan->max_doctors);
    }

    public function test_superadmin_can_toggle_vetmu_visibility_on_and_off_from_settings(): void
    {
        VetSubscriptionPlan::ensureDefaultPlans();
        $superadmin = User::factory()->create(['role' => 'superadmin', 'roles' => ['superadmin', 'admin', 'member']]);
        $admin = User::factory()->create(['role' => 'admin', 'roles' => ['admin', 'member']]);
        $owner = User::factory()->create(['role' => 'member', 'roles' => ['member']]);

        $this->actingAs($owner)->post('/vetmu/register', [
            'clinic_name' => 'Klinik Toggle Test',
            'clinic_type' => 'clinic',
            'clinic_phone' => '081555666777',
            'clinic_city' => 'Kota Semarang',
        ])->assertRedirect(route('vetmu.dashboard'));

        // Initially VetMu is visible everywhere
        $this->get('/')->assertStatus(200)->assertSee('VetMu SaaS');
        $this->actingAs($superadmin)->get(route('dashboard'))->assertStatus(200)->assertSee('Klinik & Langganan', false);
        $this->actingAs($owner)->get(route('dashboard'))->assertStatus(200)->assertSee('Buka Ruang Klinik VetMu');
        $this->get(route('vetmu.landing'))->assertStatus(200);

        // Admin can toggle VetMu visibility without accessing payment or plan settings.
        $this->actingAs($admin)
            ->postJson(route('admin.settings.toggle-vetmu'), ['enabled' => false])
            ->assertStatus(200)
            ->assertJson(['status' => 'success', 'enabled' => false]);
        $this->assertFalse(AppSetting::isEnabled('vetmu_enabled', true));

        $this->actingAs($admin)
            ->postJson(route('admin.settings.toggle-vetmu'), ['enabled' => true])
            ->assertStatus(200)
            ->assertJson(['status' => 'success', 'enabled' => true]);
        $this->assertTrue(AppSetting::isEnabled('vetmu_enabled', false));

        // Superadmin turns OFF VetMu switch from /settings
        $this->actingAs($superadmin)
            ->postJson(route('admin.settings.toggle-vetmu'), ['enabled' => false])
            ->assertStatus(200)
            ->assertJson(['status' => 'success', 'enabled' => false]);

        $this->assertFalse(AppSetting::isEnabled('vetmu_enabled', true));
        $this->get('/')->assertStatus(200)->assertDontSee('VetMu SaaS')->assertDontSee('VetMu by KucingMu (Klinik SaaS)');
        $this->actingAs($superadmin)->get(route('dashboard'))->assertStatus(200)->assertDontSee('Klinik & Langganan', false);
        $this->actingAs($owner)->get(route('dashboard'))->assertStatus(200)->assertDontSee('Buka Ruang Klinik VetMu');
        $this->get(route('vetmu.landing'))->assertStatus(404);
        $this->get(route('vetmu.register'))->assertStatus(404);
        $this->get(route('vetmu.login'))->assertStatus(404);
        $this->actingAs($owner)->get(route('vetmu.dashboard'))->assertStatus(404);

        // /settings remains open for Superadmin to turn VetMu back ON
        $this->actingAs($superadmin)->get(route('admin.settings'))
            ->assertStatus(200)
            ->assertSee('role="switch"', false);

        // Turn back ON via PUT /settings form
        $this->actingAs($superadmin)->put(route('admin.settings.update'), [
            'active_tab' => 'vetmu',
            'settings' => [
                'vetmu_enabled' => '1',
            ],
        ])->assertRedirect(route('admin.settings', ['tab' => 'vetmu']));

        $this->assertTrue(AppSetting::isEnabled('vetmu_enabled', true));
        $this->get('/')->assertStatus(200)->assertSee('VetMu SaaS');
        $this->actingAs($superadmin)->get(route('dashboard'))->assertStatus(200)->assertSee('Klinik & Langganan', false);
        $this->get(route('vetmu.landing'))->assertStatus(200);
        $this->actingAs($owner)->get(route('vetmu.dashboard'))->assertStatus(200);
    }
}
