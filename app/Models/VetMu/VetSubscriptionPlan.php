<?php

namespace App\Models\VetMu;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class VetSubscriptionPlan extends Model
{
    protected $fillable = [
        'code',
        'name',
        'slug',
        'description',
        'is_trial',
        'duration_days',
        'price',
        'max_doctors',
        'max_pharmacists',
        'max_records_per_month',
        'features',
        'is_active',
        'is_featured',
        'sort_order',
    ];

    protected $casts = [
        'is_trial' => 'boolean',
        'duration_days' => 'integer',
        'price' => 'decimal:2',
        'max_doctors' => 'integer',
        'max_pharmacists' => 'integer',
        'max_records_per_month' => 'integer',
        'features' => 'array',
        'is_active' => 'boolean',
        'is_featured' => 'boolean',
        'sort_order' => 'integer',
    ];

    /**
     * Catalog of toggleable capabilities configurable by Superadmin per plan.
     */
    public const FEATURE_DEFINITIONS = [
        'allow_team_management' => [
            'label' => 'Manajemen Tim Dokter & Farmasi',
            'desc' => 'Owner klinik dapat mendaftarkan akun dokter dan farmasi sesuai kuota paket.',
        ],
        'allow_service_pricing' => [
            'label' => 'Manajemen Biaya Layanan & Tindakan',
            'desc' => 'Kelola katalog tindakan medis, konsultasi, vaksin, dan tarif per klinik.',
        ],
        'allow_medicine_inventory' => [
            'label' => 'Manajemen Obat Klinik & Harga Resep',
            'desc' => 'Kelola harga jual obat, biaya jasa racik, dan pelacakan stok farmasi.',
        ],
        'allow_billing_invoice' => [
            'label' => 'Modul Kasir, Tagihan & Kwitansi PDF',
            'desc' => 'Pembuatan invoice kunjungan otomatis dan cetak kwitansi pembayaran.',
        ],
        'allow_prescription_copy_racikan' => [
            'label' => 'Copy Resep & Resep Racikan',
            'desc' => 'Menyalin resep antar rekam medis klinik dan membuat formula racikan.',
        ],
        'allow_custom_clinic_branding' => [
            'label' => 'Kop Surat & Logo Klinik di Cetak SOAP',
            'desc' => 'Menampilkan logo dan informasi klinik pada lembar cetak rekam medis.',
        ],
        'allow_financial_reports' => [
            'label' => 'Laporan Omzet & Statistik Klinik',
            'desc' => 'Rekap pendapatan layanan, obat, dan metode pembayaran harian/bulanan.',
        ],
        'allow_ktakumu_linking' => [
            'label' => 'Bundling: Tautkan Pasien ke Member KucingMu / KTAKuMu',
            'desc' => 'Hubungkan pasien kucing klinik ke akun Member KucingMu agar riwayat SOAP tampil di akun pemilik.',
        ],
    ];

    public function clinics()
    {
        return $this->hasMany(VetClinic::class, 'plan_id');
    }

    public function payments()
    {
        return $this->hasMany(VetSubscriptionPayment::class, 'plan_id');
    }

    public function hasFeature(string $featureKey): bool
    {
        $features = $this->features ?? [];

        return (bool) ($features[$featureKey] ?? false);
    }

    public function getFormattedPriceAttribute(): string
    {
        if ((float) $this->price <= 0) {
            return 'Gratis';
        }

        return 'Rp ' . number_format((float) $this->price, 0, ',', '.');
    }

    /**
     * Seed baseline Free Trial (7 days) and Premium plans once if table is empty.
     */
    public static function ensureDefaultPlans(): void
    {
        if (static::query()->exists()) {
            return;
        }

        static::create([
            'code' => 'free-trial-7d',
            'name' => 'Free Trial 7 Hari',
            'slug' => 'free-trial-7d',
            'description' => 'Coba operasional rekam medis SOAP klinik selama 7 hari penuh tanpa biaya.',
            'is_trial' => true,
            'duration_days' => 7,
            'price' => 0,
            'max_doctors' => 1,
            'max_pharmacists' => 1,
            'max_records_per_month' => 50,
            'features' => [
                'allow_team_management' => true,
                'allow_service_pricing' => true,
                'allow_medicine_inventory' => true,
                'allow_billing_invoice' => true,
                'allow_prescription_copy_racikan' => true,
                'allow_custom_clinic_branding' => false,
                'allow_financial_reports' => false,
                'allow_ktakumu_linking' => false,
            ],
            'is_active' => true,
            'is_featured' => false,
            'sort_order' => 1,
        ]);

        static::create([
            'code' => 'premium-monthly',
            'name' => 'VetMu Premium Bulanan',
            'slug' => Str::slug('VetMu Premium Bulanan'),
            'description' => 'Akses penuh manajemen tim klinik, tarif tindakan & resep, kasir PDF, laporan omzet, serta tautan Member KucingMu.',
            'is_trial' => false,
            'duration_days' => 30,
            'price' => 249000,
            'max_doctors' => 5,
            'max_pharmacists' => 3,
            'max_records_per_month' => null,
            'features' => [
                'allow_team_management' => true,
                'allow_service_pricing' => true,
                'allow_medicine_inventory' => true,
                'allow_billing_invoice' => true,
                'allow_prescription_copy_racikan' => true,
                'allow_custom_clinic_branding' => true,
                'allow_financial_reports' => true,
                'allow_ktakumu_linking' => true,
            ],
            'is_active' => true,
            'is_featured' => true,
            'sort_order' => 2,
        ]);

        static::create([
            'code' => 'premium-yearly',
            'name' => 'VetMu Premium Tahunan',
            'slug' => Str::slug('VetMu Premium Tahunan'),
            'description' => 'Paket tahunan untuk klinik berkembang dengan kuota tim lebih besar dan seluruh modul terintegrasi.',
            'is_trial' => false,
            'duration_days' => 365,
            'price' => 2490000,
            'max_doctors' => 15,
            'max_pharmacists' => 10,
            'max_records_per_month' => null,
            'features' => [
                'allow_team_management' => true,
                'allow_service_pricing' => true,
                'allow_medicine_inventory' => true,
                'allow_billing_invoice' => true,
                'allow_prescription_copy_racikan' => true,
                'allow_custom_clinic_branding' => true,
                'allow_financial_reports' => true,
                'allow_ktakumu_linking' => true,
            ],
            'is_active' => true,
            'is_featured' => false,
            'sort_order' => 3,
        ]);
    }
}
