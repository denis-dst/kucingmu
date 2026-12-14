<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Admin\AdminVetMuController;
use App\Models\AppSetting;
use App\Models\VetMu\VetClinic;
use App\Models\VetMu\VetSubscriptionPayment;
use App\Models\VetMu\VetSubscriptionPlan;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AppSettingController extends Controller
{
    /**
     * Show app settings editor (admin and superadmin).
     */
    public function index()
    {
        $user = Auth::user();
        if (!$user || !$user->isAdmin()) {
            abort(403);
        }

        $settings = AppSetting::all()->keyBy('key');
        $isSuperAdmin = $user->isSuperAdmin();
        $vetmuEnabled = AppSetting::isEnabled('vetmu_enabled', true);

        $vetmuPlans = collect();
        $vetmuFeatureDefinitions = [];
        $vetmuKeys = [];
        $vetmuStats = ['clinics_count' => 0, 'pending_payments' => 0];

        if ($isSuperAdmin) {
            VetSubscriptionPlan::ensureDefaultPlans();
            $vetmuPlans = VetSubscriptionPlan::withCount('clinics')->orderBy('sort_order')->get();
            $vetmuFeatureDefinitions = VetSubscriptionPlan::FEATURE_DEFINITIONS;
            $vetmuKeys = AdminVetMuController::getPaymentSettings();
            $vetmuStats = [
                'clinics_count' => VetClinic::count(),
                'pending_payments' => VetSubscriptionPayment::where('status', VetSubscriptionPayment::STATUS_PENDING)->count(),
            ];
        }

        return view('admin.settings', compact(
            'settings',
            'isSuperAdmin',
            'vetmuEnabled',
            'vetmuPlans',
            'vetmuFeatureDefinitions',
            'vetmuKeys',
            'vetmuStats'
        ));
    }

    /**
     * Update settings.
     */
    public function update(Request $request)
    {
        $user = Auth::user();
        if (!$user || !$user->isAdmin()) {
            abort(403);
        }

        $isSuperAdmin = $user->isSuperAdmin();

        // Process text, textarea, code, and select/boolean settings
        $settings = $request->input('settings', []);
        foreach ($settings as $key => $value) {
            if (str_starts_with((string) $key, 'vetmu_') && !$isSuperAdmin) {
                continue;
            }

            $setting = AppSetting::find($key);
            $normalizedValue = $value ?? '';

            if ($setting && $setting->type !== 'file') {
                if ($setting->type === 'boolean' && $value === null) {
                    $normalizedValue = '0';
                }
                $setting->update(['value' => $normalizedValue]);
            } elseif (!$setting) {
                $type = in_array($key, ['vetmu_enabled', 'vetmu_xendit_enabled', 'vetmu_registration_enabled'], true) ? 'boolean' : 'text';
                AppSetting::create([
                    'key' => $key,
                    'value' => $normalizedValue,
                    'label' => ucwords(str_replace('_', ' ', (string) $key)),
                    'type' => $type,
                ]);
            }
        }

        // Process file settings (logo, favicon, etc.)
        if ($request->hasFile('settings')) {
            $files = $request->file('settings');
            foreach ($files as $key => $file) {
                if ($file && $file->isValid()) {
                    $setting = AppSetting::find($key);
                    if ($setting && $setting->type === 'file') {
                        // Delete old file if exists
                        if ($setting->value) {
                            \Illuminate\Support\Facades\Storage::disk('public')->delete($setting->value);
                        }
                        // Store new file
                        $path = $this->processAndStoreSettingFile($file, $key);
                        $setting->update(['value' => $path]);
                    }
                }
            }
        }

        // Clear settings cache so changes take effect immediately
        AppSetting::clearCache();

        $allowedTabs = ['analytics', 'general', 'branding', 'features', 'vetmu', 'vetmu_plans'];
        $activeTab = in_array($request->input('active_tab'), $allowedTabs, true)
            ? $request->input('active_tab')
            : 'analytics';

        return redirect()->route('admin.settings', ['tab' => $activeTab])
            ->with('success', 'Pengaturan aplikasi berhasil diperbarui.');
    }

    /**
     * Toggle VetMu feature visibility ON/OFF immediately (Superadmin only).
     */
    public function toggleVetMu(Request $request)
    {
        $user = Auth::user();
        if (!$user || !$user->isSuperAdmin()) {
            abort(403, 'Hanya Superadmin yang dapat mengatur visibilitas fitur VetMu.');
        }

        $enabled = $request->has('enabled')
            ? $request->boolean('enabled')
            : !AppSetting::isEnabled('vetmu_enabled', true);

        AppSetting::updateOrCreate(
            ['key' => 'vetmu_enabled'],
            [
                'value' => $enabled ? '1' : '0',
                'label' => 'Tampilkan Fitur VetMu SaaS',
                'type' => 'boolean',
            ]
        );

        AppSetting::clearCache();

        $message = $enabled
            ? 'Fitur VetMu sekarang TAMPIL (ON) di seluruh menu dan rute.'
            : 'Fitur VetMu sekarang DISEMBUNYIKAN (OFF) dari menu publik, sidebar, dan rute.';

        if ($request->expectsJson()) {
            return response()->json([
                'status' => 'success',
                'enabled' => $enabled,
                'message' => $message,
            ]);
        }

        return redirect()->route('admin.settings', ['tab' => $request->input('active_tab', 'vetmu')])
            ->with('success', $message);
    }

    /**
     * Process and store file using native PHP to avoid filesystem adapter issues,
     * applying high-performance dimensions and compression for web assets.
     */
    private function processAndStoreSettingFile($file, string $settingKey = ''): string
    {
        $extension = strtolower($file->getClientOriginalExtension() ?: 'png');
        $isFavicon = str_contains($settingKey, 'favicon');
        $isLogo = str_contains($settingKey, 'logo');

        $filename = 'settings/' . uniqid() . '.' . $extension;
        $fullPath = storage_path('app/public/' . $filename);
        
        if (!file_exists(dirname($fullPath))) {
            mkdir(dirname($fullPath), 0755, true);
        }

        $isImage = in_array($extension, ['jpg', 'jpeg', 'png', 'webp']);

        if ($isImage) {
            $binary = file_get_contents($file->getPathname());
            $sourceImage = @imagecreatefromstring($binary);
            
            if ($sourceImage) {
                $origWidth = imagesx($sourceImage);
                $origHeight = imagesy($sourceImage);
                
                // Appropriate max dimensions for logos/favicons vs general banners
                if ($isFavicon) {
                    $maxDim = 64;
                } elseif ($isLogo) {
                    $maxDim = 256; // High DPI 2x retina for 32px-128px logos
                } else {
                    $maxDim = 600;
                }

                $newWidth = $origWidth;
                $newHeight = $origHeight;

                if ($origWidth > $maxDim || $origHeight > $maxDim) {
                    $ratio = min($maxDim / $origWidth, $maxDim / $origHeight);
                    $newWidth = max(1, (int) round($origWidth * $ratio));
                    $newHeight = max(1, (int) round($origHeight * $ratio));
                }

                $resized = imagecreatetruecolor($newWidth, $newHeight);

                // Preserve transparency for PNG and WebP
                if (in_array($extension, ['png', 'webp'])) {
                    imagealphablending($resized, false);
                    imagesavealpha($resized, true);
                    $transparent = imagecolorallocatealpha($resized, 255, 255, 255, 127);
                    imagefilledrectangle($resized, 0, 0, $newWidth, $newHeight, $transparent);
                } else {
                    $white = imagecolorallocate($resized, 255, 255, 255);
                    imagefill($resized, 0, 0, $white);
                }

                imagecopyresampled($resized, $sourceImage, 0, 0, 0, 0, $newWidth, $newHeight, $origWidth, $origHeight);
                imagedestroy($sourceImage);

                if ($extension === 'png') {
                    imagepng($resized, $fullPath, 9); // Max compression
                } elseif ($extension === 'webp' && function_exists('imagewebp')) {
                    imagewebp($resized, $fullPath, 85);
                } else {
                    imagejpeg($resized, $fullPath, 85);
                }
                imagedestroy($resized);
                
                return $filename;
            }
        }

        // Fallback for .ico or if GD fails
        file_put_contents($fullPath, file_get_contents($file->getPathname()));
        
        return $filename;
    }
}
