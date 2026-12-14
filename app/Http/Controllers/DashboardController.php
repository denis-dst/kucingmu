<?php

namespace App\Http\Controllers;

use App\Models\Cat;
use App\Models\CatPhoto;
use App\Models\Appointment;
use App\Models\MedicalRecord;
use App\Models\KtamCard;
use App\Models\MasterWilayah;
use App\Models\MasterBreed;
use App\Models\User;
use App\Models\AppSetting;
use App\Models\PtmaCatCensus;
use App\Models\StrayCatSurvey;
use App\Models\Prescription;
use App\Models\Event;
use App\Services\KtamService;
use App\Services\ImageCompressionService;
use Carbon\Carbon;
use App\Mail\RegistrationSuccessMail;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Cache;

class DashboardController extends Controller
{
    /**
     * Show the application dashboard based on active workspace role.
     */
    public function index(Request $request)
    {
        /** @var \App\Models\User $user */
        $user = Auth::user();
        $activeRole = $user->getActiveRole();

        if (in_array($activeRole, ['admin', 'superadmin'])) {
            return $this->adminDashboard($request);
        } elseif ($activeRole === 'verifikator') {
            return $this->verifikatorDashboard($request);
        } elseif ($activeRole === 'dokter') {
            return $this->dokterDashboard($request);
        } elseif ($activeRole === 'farmasi') {
            return $this->farmasiDashboard($request);
        } elseif ($activeRole === 'volunteer') {
            return $this->volunteerDashboard();
        } else {
            return $this->memberDashboard($request);
        }
    }

    /**
     * Switch user active workspace role context.
     */
    public function switchWorkspace(Request $request, ?string $role = null)
    {
        /** @var \App\Models\User $user */
        $user = Auth::user();
        $targetRole = strtolower(trim($role ?: $request->input('role', 'member')));

        if (!$user->hasRole($targetRole)) {
            return redirect()->back()->with('error', 'Anda tidak memiliki hak akses untuk ruang kerja tersebut.');
        }

        $user->setActiveRole($targetRole);
        $meta = User::getWorkspaceMeta($targetRole);

        return redirect()->route('dashboard')->with('success', "Beralih ke {$meta['name']}.");
    }

    /**
     * Render Admin Dashboard with sorting and status filtering.
     */
    protected function adminDashboard(Request $request)
    {
        // Combined aggregation queries to minimize database roundtrips
        $catStats = Cat::selectRaw("
            COUNT(*) as total,
            COUNT(CASE WHEN status IS NULL OR status IN ('alive', 'hidup') THEN 1 END) as alive,
            COUNT(CASE WHEN status IN ('deceased', 'mati') THEN 1 END) as deceased
        ")->first();

        $userStats = User::selectRaw("
            COUNT(*) as total,
            COUNT(CASE WHEN role = 'member' OR roles LIKE '%\"member\"%' THEN 1 END) as member,
            COUNT(CASE WHEN role = 'verifikator' OR roles LIKE '%\"verifikator\"%' THEN 1 END) as verifikator,
            COUNT(CASE WHEN role = 'dokter' OR roles LIKE '%\"dokter\"%' THEN 1 END) as dokter,
            COUNT(CASE WHEN role = 'volunteer' OR roles LIKE '%\"volunteer\"%' THEN 1 END) as volunteer,
            COUNT(CASE WHEN role IN ('admin', 'superadmin') OR roles LIKE '%\"admin\"%' OR roles LIKE '%\"superadmin\"%' THEN 1 END) as admin
        ")->first();

        $ktamCount = KtamCard::whereNotNull('ktam_number')->where('ktam_number', '!=', '')->count();
        $needVerificationCount = Cat::where(function($q) {
            $q->whereNull('unique_code')->orWhere('unique_code', '');
        })->whereHas('medicalRecords')->count();
        $unverifiedCount = Cat::where(function($q) {
            $q->whereNull('unique_code')->orWhere('unique_code', '');
        })->whereDoesntHave('medicalRecords')->count();
        $pendingVerificationCount = $needVerificationCount + $unverifiedCount;

        $stats = [
            'cats_count' => (int) ($catStats->total ?? 0),
            'cats_alive_count' => (int) ($catStats->alive ?? 0),
            'cats_deceased_count' => (int) ($catStats->deceased ?? 0),
            'appointments_count' => Appointment::count(),
            'records_count' => MedicalRecord::count(),
            'ktam_count' => $ktamCount,
            'need_verification_count' => $needVerificationCount,
            'unverified_count' => $unverifiedCount,
            'pending_verification_count' => $pendingVerificationCount,

            // User Role Statistics matching /admin/users
            'users_total' => (int) ($userStats->total ?? 0),
            'users_member' => (int) ($userStats->member ?? 0),
            'users_verifikator' => (int) ($userStats->verifikator ?? 0),
            'users_dokter' => (int) ($userStats->dokter ?? 0),
            'users_volunteer' => (int) ($userStats->volunteer ?? 0),
            'users_admin' => (int) ($userStats->admin ?? 0),
        ];

        $catQuery = Cat::with(['owner', 'ktamCard.verifier', 'verifier', 'photos', 'medicalRecords.vet', 'wilayah']);

        // Filter status kehidupan: all, alive, deceased
        $statusFilter = $request->filled('status') ? strtolower(trim($request->status)) : 'all';
        if ($statusFilter === 'alive') {
            $catQuery->where(function($q) {
                $q->whereNull('cats.status')->orWhereIn('cats.status', ['alive', 'hidup']);
            });
        } elseif ($statusFilter === 'deceased') {
            $catQuery->whereIn('cats.status', ['deceased', 'mati']);
        }

        // Filter status penerbitan KTAKuMu: all, issued, need_verification, unverified, pending
        $ktamStatusFilter = $request->filled('ktam_status') ? strtolower(trim($request->ktam_status)) : 'all';
        if ($ktamStatusFilter === 'issued' || $ktamStatusFilter === 'terbit') {
            $catQuery->whereNotNull('cats.unique_code')->where('cats.unique_code', '!=', '')->whereHas('ktamCard');
        } elseif ($ktamStatusFilter === 'need_verification' || $ktamStatusFilter === 'perlu_verifikasi') {
            $catQuery->where(function($q) {
                $q->whereNull('cats.unique_code')->orWhere('cats.unique_code', '');
            })->whereHas('medicalRecords');
        } elseif ($ktamStatusFilter === 'unverified' || $ktamStatusFilter === 'belum_verifikasi') {
            $catQuery->where(function($q) {
                $q->whereNull('cats.unique_code')->orWhere('cats.unique_code', '');
            })->whereDoesntHave('medicalRecords');
        } elseif ($ktamStatusFilter === 'pending') {
            $catQuery->where(function($q) {
                $q->whereNull('cats.unique_code')->orWhere('cats.unique_code', '');
            });
        }

        // Search query
        if ($request->filled('search')) {
            $search = trim($request->search);
            $catQuery->where(function($q) use ($search) {
                $q->where('cats.name', 'like', "%{$search}%")
                  ->orWhere('cats.breed', 'like', "%{$search}%")
                  ->orWhere('cats.unique_code', 'like', "%{$search}%")
                  ->orWhere('cats.color', 'like', "%{$search}%")
                  ->orWhere('cats.gender', 'like', "%{$search}%")
                  ->orWhere('cats.status', 'like', "%{$search}%")
                  ->orWhereHas('owner', function($oq) use ($search) {
                      $oq->where('name', 'like', "%{$search}%")
                         ->orWhere('phone', 'like', "%{$search}%")
                         ->orWhere('muhammadiyah_id', 'like', "%{$search}%")
                         ->orWhere('email', 'like', "%{$search}%");
                  })
                  ->orWhereHas('ktamCard', function($kq) use ($search) {
                      $kq->where('ktam_number', 'like', "%{$search}%");
                  });
            });
        }

        // Sorting: default to unique_code (Nomor Urut NIAKuMu)
        $sort = $request->get('sort', 'unique_code');
        $direction = strtolower($request->get('direction', 'asc')) === 'desc' ? 'desc' : 'asc';

        switch ($sort) {
            case 'unique_code':
            case 'ktam':
            case 'niakumu':
                $catQuery->orderByNiakumuSequence($direction);
                break;
            case 'name':
                $catQuery->orderBy('cats.name', $direction);
                break;
            case 'owner':
                $catQuery->join('users', 'cats.user_id', '=', 'users.id')
                    ->select('cats.*')
                    ->orderBy('users.name', $direction);
                break;
            case 'breed':
                $catQuery->orderBy('cats.breed', $direction);
                break;
            case 'gender':
                $catQuery->orderBy('cats.gender', $direction);
                break;
            case 'dob':
            case 'date_of_birth':
                $catQuery->orderBy('cats.date_of_birth', $direction);
                break;
            case 'status':
                $catQuery->orderBy('cats.status', $direction);
                break;
            case 'wilayah':
                $catQuery->orderBy('cats.wilayah_code', $direction);
                break;
            case 'created_at':
                $catQuery->orderBy('cats.created_at', $direction);
                break;
            default:
                $catQuery->orderByNiakumuSequence($direction);
                break;
        }

        $cats = $catQuery->paginate(10)->withQueryString();
        $appointments = Appointment::whereHas('cat')->with(['cat.owner', 'cat.photos'])->orderBy('date', 'desc')->take(5)->get();
        $analytics = $this->getExecutiveAnalyticsData();

        return view('admin.dashboard', compact('stats', 'cats', 'appointments', 'sort', 'direction', 'statusFilter', 'ktamStatusFilter', 'analytics'));
    }

    /**
     * Compile executive charts and GIS geo-mapping data for executive overview.
     */
    protected function getExecutiveAnalyticsData(): array
    {
        return Cache::remember('dashboard.executive_analytics', 300, function () {
            return $this->buildExecutiveAnalyticsData();
        });
    }

    protected function buildExecutiveAnalyticsData(): array
    {
        // 1. Daily Trend (Last 30 Days)
        $startDaily = Carbon::now()->subDays(29)->startOfDay();
        $endDaily = Carbon::now()->endOfDay();

        $catDailyRaw = Cat::whereBetween('created_at', [$startDaily, $endDaily])
            ->selectRaw('DATE(created_at) as date, COUNT(*) as total')
            ->groupBy('date')
            ->pluck('total', 'date')
            ->all();

        $userDailyRaw = User::whereBetween('created_at', [$startDaily, $endDaily])
            ->selectRaw('DATE(created_at) as date, COUNT(*) as total')
            ->groupBy('date')
            ->pluck('total', 'date')
            ->all();

        $dailyLabels = [];
        $dailyCatData = [];
        $dailyUserData = [];
        $cursor = clone $startDaily;
        while ($cursor <= $endDaily) {
            $d = $cursor->format('Y-m-d');
            $dailyLabels[] = $cursor->translatedFormat('d M');
            $dailyCatData[] = (int) ($catDailyRaw[$d] ?? 0);
            $dailyUserData[] = (int) ($userDailyRaw[$d] ?? 0);
            $cursor->addDay();
        }

        // 2. Monthly Trend (Last 12 Months)
        $startMonthly = Carbon::now()->subMonths(11)->startOfMonth();
        $dateFormatExpr = DB::getDriverName() === 'sqlite'
            ? "strftime('%Y-%m', created_at)"
            : "DATE_FORMAT(created_at, '%Y-%m')";

        $catMonthlyRaw = Cat::where('created_at', '>=', $startMonthly)
            ->selectRaw("{$dateFormatExpr} as ym, COUNT(*) as total")
            ->groupBy('ym')
            ->pluck('total', 'ym')
            ->all();

        $userMonthlyRaw = User::where('created_at', '>=', $startMonthly)
            ->selectRaw("{$dateFormatExpr} as ym, COUNT(*) as total")
            ->groupBy('ym')
            ->pluck('total', 'ym')
            ->all();

        $monthlyLabels = [];
        $monthlyCatData = [];
        $monthlyUserData = [];
        $mCursor = clone $startMonthly;
        for ($i = 0; $i < 12; $i++) {
            $ym = $mCursor->format('Y-m');
            $monthlyLabels[] = $mCursor->translatedFormat('M Y');
            $monthlyCatData[] = (int) ($catMonthlyRaw[$ym] ?? 0);
            $monthlyUserData[] = (int) ($userMonthlyRaw[$ym] ?? 0);
            $mCursor->addMonth();
        }

        // 3. Wilayah Coordinates & Statistics (Top Regions for Bar & Map)
        $coordsMap = [
            '34' => ['name' => 'D.I. Yogyakarta', 'singkatan' => 'DIY', 'lat' => -7.7956, 'lng' => 110.3695],
            '33' => ['name' => 'Jawa Tengah', 'singkatan' => 'JATENG', 'lat' => -7.1510, 'lng' => 110.1403],
            '35' => ['name' => 'Jawa Timur', 'singkatan' => 'JATIM', 'lat' => -7.5361, 'lng' => 112.2384],
            '31' => ['name' => 'DKI Jakarta', 'singkatan' => 'DKI', 'lat' => -6.2088, 'lng' => 106.8456],
            '32' => ['name' => 'Jawa Barat', 'singkatan' => 'JABAR', 'lat' => -6.9147, 'lng' => 107.6098],
            '36' => ['name' => 'Banten', 'singkatan' => 'BANTEN', 'lat' => -6.4058, 'lng' => 106.0640],
            '11' => ['name' => 'Aceh', 'singkatan' => 'ACEH', 'lat' => 4.6951, 'lng' => 96.7494],
            '12' => ['name' => 'Sumatera Utara', 'singkatan' => 'SUMUT', 'lat' => 2.1154, 'lng' => 99.5451],
            '13' => ['name' => 'Sumatera Barat', 'singkatan' => 'SUMBAR', 'lat' => -0.7399, 'lng' => 100.8000],
            '14' => ['name' => 'Riau', 'singkatan' => 'RIAU', 'lat' => 0.2933, 'lng' => 101.7068],
            '15' => ['name' => 'Jambi', 'singkatan' => 'JAMBI', 'lat' => -1.6101, 'lng' => 103.6131],
            '16' => ['name' => 'Sumatera Selatan', 'singkatan' => 'SUMSEL', 'lat' => -3.3194, 'lng' => 104.9144],
            '17' => ['name' => 'Bengkulu', 'singkatan' => 'BENGKULU', 'lat' => -3.5778, 'lng' => 102.3464],
            '18' => ['name' => 'Lampung', 'singkatan' => 'LAMPUNG', 'lat' => -4.5586, 'lng' => 105.4068],
            '19' => ['name' => 'Kep. Bangka Belitung', 'singkatan' => 'BABEL', 'lat' => -2.7411, 'lng' => 106.4406],
            '21' => ['name' => 'Kepulauan Riau', 'singkatan' => 'KEPRI', 'lat' => 3.9457, 'lng' => 108.1429],
            '51' => ['name' => 'Bali', 'singkatan' => 'BALI', 'lat' => -8.4095, 'lng' => 115.1889],
            '52' => ['name' => 'Nusa Tenggara Barat', 'singkatan' => 'NTB', 'lat' => -8.6529, 'lng' => 117.3616],
            '53' => ['name' => 'Nusa Tenggara Timur', 'singkatan' => 'NTT', 'lat' => -8.6574, 'lng' => 121.0794],
            '61' => ['name' => 'Kalimantan Barat', 'singkatan' => 'KALBAR', 'lat' => -0.2787, 'lng' => 111.4753],
            '62' => ['name' => 'Kalimantan Tengah', 'singkatan' => 'KALTENG', 'lat' => -1.6815, 'lng' => 113.3824],
            '63' => ['name' => 'Kalimantan Selatan', 'singkatan' => 'KALSEL', 'lat' => -3.0926, 'lng' => 115.2838],
            '64' => ['name' => 'Kalimantan Timur', 'singkatan' => 'KALTIM', 'lat' => 0.5387, 'lng' => 116.4194],
            '65' => ['name' => 'Kalimantan Utara', 'singkatan' => 'KALTARA', 'lat' => 2.7259, 'lng' => 116.9110],
            '71' => ['name' => 'Sulawesi Utara', 'singkatan' => 'SULUT', 'lat' => 0.6247, 'lng' => 123.9750],
            '72' => ['name' => 'Sulawesi Tengah', 'singkatan' => 'SULTENG', 'lat' => -1.4300, 'lng' => 121.4456],
            '73' => ['name' => 'Sulawesi Selatan', 'singkatan' => 'SULSEL', 'lat' => -3.6687, 'lng' => 119.9741],
            '74' => ['name' => 'Sulawesi Tenggara', 'singkatan' => 'SULTRA', 'lat' => -4.1449, 'lng' => 122.1746],
            '75' => ['name' => 'Gorontalo', 'singkatan' => 'GORONTALO', 'lat' => 0.6999, 'lng' => 122.4467],
            '76' => ['name' => 'Sulawesi Barat', 'singkatan' => 'SULBAR', 'lat' => -2.8441, 'lng' => 119.2321],
            '81' => ['name' => 'Maluku', 'singkatan' => 'MALUKU', 'lat' => -3.2385, 'lng' => 130.1453],
            '82' => ['name' => 'Maluku Utara', 'singkatan' => 'MALUT', 'lat' => 1.5709, 'lng' => 127.8088],
            '91' => ['name' => 'Papua', 'singkatan' => 'PAPUA', 'lat' => -4.2699, 'lng' => 138.0804],
            '92' => ['name' => 'Papua Barat', 'singkatan' => 'PAPBAR', 'lat' => -1.3361, 'lng' => 133.1747],
            '00' => ['name' => 'Pusat (PP Muhammadiyah)', 'singkatan' => 'PUSAT', 'lat' => -6.1754, 'lng' => 106.8272],
        ];

        $masterWilayahDb = MasterWilayah::all()->keyBy('kode');

        $wilayahCatStats = Cat::selectRaw('
                wilayah_code,
                COUNT(*) as total_cats,
                COUNT(CASE WHEN unique_code IS NOT NULL AND unique_code != "" THEN 1 END) as ktam_issued
            ')
            ->whereNotNull('wilayah_code')
            ->where('wilayah_code', '!=', '')
            ->groupBy('wilayah_code')
            ->orderByDesc('total_cats')
            ->get();

        $barLabels = [];
        $barData = [];
        $mapLocations = [];

        foreach ($wilayahCatStats as $stat) {
            $code = (string) $stat->wilayah_code;
            $meta = $coordsMap[$code] ?? null;
            $dbName = $masterWilayahDb->get($code)?->nama ?? ($meta['name'] ?? "Wilayah {$code}");
            $shortName = $masterWilayahDb->get($code)?->singkatan ?? ($meta['singkatan'] ?? $code);

            if (count($barLabels) < 8) {
                $barLabels[] = $shortName ?: $dbName;
                $barData[] = (int) $stat->total_cats;
            }

            if ($meta) {
                $mapLocations[] = [
                    'code' => $code,
                    'name' => $dbName,
                    'short_name' => $shortName,
                    'total_cats' => (int) $stat->total_cats,
                    'ktam_issued' => (int) $stat->ktam_issued,
                    'lat' => $meta['lat'],
                    'lng' => $meta['lng'],
                ];
            }
        }

        // Include representative / major centers for full map coverage
        foreach ($coordsMap as $code => $meta) {
            if (!collect($mapLocations)->contains('code', $code)) {
                $dbName = $masterWilayahDb->get($code)?->nama ?? $meta['name'];
                $mapLocations[] = [
                    'code' => $code,
                    'name' => $dbName,
                    'short_name' => $meta['singkatan'],
                    'total_cats' => 0,
                    'ktam_issued' => 0,
                    'lat' => $meta['lat'],
                    'lng' => $meta['lng'],
                ];
            }
        }

        // 4. Donut: Breed / Ras Distribution
        $breedStats = Cat::selectRaw('COALESCE(NULLIF(TRIM(breed), ""), "Lainnya") as breed_name, COUNT(*) as total')
            ->groupBy('breed_name')
            ->orderByDesc('total')
            ->take(6)
            ->get();

        $breedLabels = $breedStats->pluck('breed_name')->all();
        $breedData = $breedStats->pluck('total')->map(fn($v) => (int)$v)->all();

        // 5. Donut: Status Penerbitan KTAKuMu
        $ktamIssued = KtamCard::whereNotNull('ktam_number')->where('ktam_number', '!=', '')->count();
        $ktamPendingMedis = Cat::where(function($q) {
            $q->whereNull('unique_code')->orWhere('unique_code', '');
        })->whereHas('medicalRecords')->count();
        $ktamUnverified = Cat::where(function($q) {
            $q->whereNull('unique_code')->orWhere('unique_code', '');
        })->whereDoesntHave('medicalRecords')->count();

        $ktamPieLabels = ['KTAKuMu Terbit', 'Perlu Verifikasi', 'Belum Verifikasi'];
        $ktamPieData = [$ktamIssued, $ktamPendingMedis, $ktamUnverified];

        // 6. Donut: Gender Distribution
        $maleCount = Cat::whereIn('gender', ['male', 'jantan'])->count();
        $femaleCount = Cat::whereIn('gender', ['female', 'betina'])->count();
        $unknownGender = Cat::whereNotIn('gender', ['male', 'jantan', 'female', 'betina'])->orWhereNull('gender')->count();

        $genderPieLabels = ['Jantan (♂)', 'Betina (♀)', 'Belum Diketahui'];
        $genderPieData = [$maleCount, $femaleCount, $unknownGender];

        return [
            'daily' => [
                'labels' => $dailyLabels,
                'cats' => $dailyCatData,
                'users' => $dailyUserData,
            ],
            'monthly' => [
                'labels' => $monthlyLabels,
                'cats' => $monthlyCatData,
                'users' => $monthlyUserData,
            ],
            'barWilayah' => [
                'labels' => $barLabels,
                'data' => $barData,
            ],
            'mapLocations' => $mapLocations,
            'breeds' => [
                'labels' => $breedLabels,
                'data' => $breedData,
            ],
            'ktamPie' => [
                'labels' => $ktamPieLabels,
                'data' => $ktamPieData,
            ],
            'genderPie' => [
                'labels' => $genderPieLabels,
                'data' => $genderPieData,
            ],
        ];
    }

    /**
     * Render Verifikator Dashboard.
     * Focused specifically on reviewing registered cats, checking medical records, and issuing KTAM cards.
     */
    protected function verifikatorDashboard(Request $request)
    {
        // Combined aggregation queries to minimize database roundtrips
        $catStats = Cat::selectRaw("
            COUNT(*) as total,
            COUNT(CASE WHEN status IS NULL OR status IN ('alive', 'hidup') THEN 1 END) as alive,
            COUNT(CASE WHEN status IN ('deceased', 'mati') THEN 1 END) as deceased
        ")->first();

        $ktamCount = KtamCard::whereNotNull('ktam_number')->where('ktam_number', '!=', '')->count();
        $needVerificationCount = Cat::where(function($q) {
            $q->whereNull('unique_code')->orWhere('unique_code', '');
        })->whereHas('medicalRecords')->count();
        $unverifiedCount = Cat::where(function($q) {
            $q->whereNull('unique_code')->orWhere('unique_code', '');
        })->whereDoesntHave('medicalRecords')->count();
        $pendingVerificationCount = $needVerificationCount + $unverifiedCount;
        $myVerifiedCount = KtamCard::where('verified_by', Auth::id())->count();

        $stats = [
            'cats_count' => (int) ($catStats->total ?? 0),
            'cats_alive_count' => (int) ($catStats->alive ?? 0),
            'cats_deceased_count' => (int) ($catStats->deceased ?? 0),
            'ktam_count' => $ktamCount,
            'need_verification_count' => $needVerificationCount,
            'unverified_count' => $unverifiedCount,
            'pending_verification_count' => $pendingVerificationCount,
            'my_verified_count' => $myVerifiedCount,
        ];

        $catQuery = Cat::with(['owner', 'ktamCard.verifier', 'verifier', 'photos', 'medicalRecords.vet', 'wilayah']);

        // Filter status kehidupan: all, alive, deceased
        $statusFilter = $request->filled('status') ? strtolower(trim($request->status)) : 'all';
        if ($statusFilter === 'alive') {
            $catQuery->where(function($q) {
                $q->whereNull('cats.status')->orWhereIn('cats.status', ['alive', 'hidup']);
            });
        } elseif ($statusFilter === 'deceased') {
            $catQuery->whereIn('cats.status', ['deceased', 'mati']);
        }

        // Filter status penerbitan KTAKuMu: all, issued, need_verification, unverified, pending
        $ktamStatusFilter = $request->filled('ktam_status') ? strtolower(trim($request->ktam_status)) : 'all';
        if ($ktamStatusFilter === 'issued' || $ktamStatusFilter === 'terbit') {
            $catQuery->whereNotNull('cats.unique_code')->where('cats.unique_code', '!=', '')->whereHas('ktamCard');
        } elseif ($ktamStatusFilter === 'need_verification' || $ktamStatusFilter === 'perlu_verifikasi') {
            $catQuery->where(function($q) {
                $q->whereNull('cats.unique_code')->orWhere('cats.unique_code', '');
            })->whereHas('medicalRecords');
        } elseif ($ktamStatusFilter === 'unverified' || $ktamStatusFilter === 'belum_verifikasi') {
            $catQuery->where(function($q) {
                $q->whereNull('cats.unique_code')->orWhere('cats.unique_code', '');
            })->whereDoesntHave('medicalRecords');
        } elseif ($ktamStatusFilter === 'pending') {
            $catQuery->where(function($q) {
                $q->whereNull('cats.unique_code')->orWhere('cats.unique_code', '');
            });
        }

        // Search query
        if ($request->filled('search')) {
            $search = trim($request->search);
            $catQuery->where(function($q) use ($search) {
                $q->where('cats.name', 'like', "%{$search}%")
                  ->orWhere('cats.breed', 'like', "%{$search}%")
                  ->orWhere('cats.unique_code', 'like', "%{$search}%")
                  ->orWhere('cats.color', 'like', "%{$search}%")
                  ->orWhere('cats.gender', 'like', "%{$search}%")
                  ->orWhere('cats.status', 'like', "%{$search}%")
                  ->orWhereHas('owner', function($oq) use ($search) {
                      $oq->where('name', 'like', "%{$search}%")
                         ->orWhere('phone', 'like', "%{$search}%")
                         ->orWhere('muhammadiyah_id', 'like', "%{$search}%")
                         ->orWhere('email', 'like', "%{$search}%");
                  })
                  ->orWhereHas('ktamCard', function($kq) use ($search) {
                      $kq->where('ktam_number', 'like', "%{$search}%");
                  });
            });
        }

        // Sorting: default to unique_code (Nomor Urut NIAKuMu)
        $sort = $request->get('sort', 'unique_code');
        $direction = strtolower($request->get('direction', 'asc')) === 'desc' ? 'desc' : 'asc';

        switch ($sort) {
            case 'unique_code':
            case 'ktam':
            case 'niakumu':
                $catQuery->orderByNiakumuSequence($direction);
                break;
            case 'name':
                $catQuery->orderBy('cats.name', $direction);
                break;
            case 'owner':
                $catQuery->join('users', 'cats.user_id', '=', 'users.id')
                    ->select('cats.*')
                    ->orderBy('users.name', $direction);
                break;
            case 'breed':
                $catQuery->orderBy('cats.breed', $direction);
                break;
            case 'gender':
                $catQuery->orderBy('cats.gender', $direction);
                break;
            case 'dob':
            case 'date_of_birth':
                $catQuery->orderBy('cats.date_of_birth', $direction);
                break;
            case 'status':
                $catQuery->orderBy('cats.status', $direction);
                break;
            case 'wilayah':
                $catQuery->orderBy('cats.wilayah_code', $direction);
                break;
            case 'created_at':
                $catQuery->orderBy('cats.created_at', $direction);
                break;
            default:
                $catQuery->orderByNiakumuSequence($direction);
                break;
        }

        $cats = $catQuery->paginate(10)->withQueryString();

        return view('verifikator.dashboard', compact('stats', 'cats', 'sort', 'direction', 'statusFilter', 'ktamStatusFilter'));
    }

    /**
     * Render Vet Dashboard.
     */
    protected function dokterDashboard(?Request $request = null)
    {
        $request = $request ?: request();

        // Queue for today
        Appointment::internal()->whereIn('status', ['scheduled', 'checked_in'])
            ->whereHas('trashedMedicalRecords')
            ->whereDoesntHave('medicalRecords')
            ->update(['status' => 'cancelled']);

        $queue = Appointment::internal()->whereHas('cat')->with(['cat.owner', 'cat.photos', 'cat.ktamCard', 'medicalRecord'])
            ->whereIn('status', ['scheduled', 'checked_in'])
            ->whereDate('date', Carbon::today())
            ->whereDoesntHave('trashedMedicalRecords')
            ->orderBy('status', 'desc') // checked_in first
            ->orderBy('id', 'asc')
            ->get();

        $today = Carbon::today();
        $draftFilter = $request->input('draft_filter', 'today'); // 'today' (default) atau 'all'

        $draftBaseQuery = MedicalRecord::internal()->whereIn('status', ['draft', 'in_progress'])
            ->with(['cat.owner', 'cat.photos', 'doctor', 'creator']);

        $allDraftsCount = (clone $draftBaseQuery)->count();
        $todayDraftsCount = (clone $draftBaseQuery)->whereDate('created_at', $today)->count();

        // Filter pemeriksaan berjalan: Hari Ini vs Semua Tanggal
        if ($draftFilter === 'today') {
            $draftBaseQuery->whereDate('created_at', $today);
        }

        $inProgressDrafts = $draftBaseQuery->latest('created_at')->get();

        $recentRecords = MedicalRecord::internal()->whereHas('cat')->with(['cat.owner', 'cat.photos', 'appointment', 'primaryDiagnosis', 'prescriptions', 'doctor', 'creator'])
            ->latest()
            ->take(10)
            ->get();

        $stats = [
            'today_queue' => $queue->count(),
            'in_progress' => $inProgressDrafts->count(),
            'today_in_progress' => $todayDraftsCount,
            'all_in_progress' => $allDraftsCount,
            'completed' => MedicalRecord::internal()->where('status', 'completed')->count(),
            'total_prescriptions' => \App\Models\Prescription::whereHas('medicalRecord', fn ($q) => $q->internal())->where('status', 'issued')->count(),
        ];

        return view('dokter.dashboard', compact('queue', 'inProgressDrafts', 'recentRecords', 'stats', 'draftFilter', 'allDraftsCount', 'todayDraftsCount'));
    }

    /**
     * Render Volunteer Dashboard (Sensus PTMA & eSurveillance Kucing Liar).
     */
    protected function volunteerDashboard()
    {
        $recentCensus = PtmaCatCensus::with(['volunteer'])->latest()->take(10)->get();
        $recentSurveys = StrayCatSurvey::latest()->take(10)->get();
        $totalCensusCount = PtmaCatCensus::count();
        $totalSurveyCount = StrayCatSurvey::count();

        return view('volunteer.dashboard', compact('recentCensus', 'recentSurveys', 'totalCensusCount', 'totalSurveyCount'));
    }

    /**
     * Render Pharmacy (Farmasi & Apotek) Dashboard.
     */
    protected function farmasiDashboard(Request $request)
    {
        return redirect()->route('farmasi.prescriptions.index');
    }

    /**
     * Render Member Dashboard with sorting and status filtering.
     */
    protected function memberDashboard(?Request $request = null)
    {
        $request = $request ?: request();
        $catQuery = Auth::user()->cats()->with([
            'ktamCard',
            'medicalRecords',
            'completedMedicalRecords.doctor',
            'completedMedicalRecords.primaryDiagnosis',
            'photos',
            'wilayah'
        ]);

        // Filter status: all, alive, deceased
        $statusFilter = $request->filled('status') ? strtolower(trim($request->status)) : 'all';
        if ($statusFilter === 'alive') {
            $catQuery->where(function($q) {
                $q->whereNull('status')->orWhereIn('status', ['alive', 'hidup']);
            });
        } elseif ($statusFilter === 'deceased') {
            $catQuery->whereIn('status', ['deceased', 'mati']);
        }

        if ($request->filled('search')) {
            $search = trim($request->search);
            $catQuery->where(function($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('breed', 'like', "%{$search}%")
                  ->orWhere('color', 'like', "%{$search}%")
                  ->orWhere('unique_code', 'like', "%{$search}%");
            });
        }

        // Sorting
        $sort = $request->get('sort', 'created_at');
        $direction = strtolower($request->get('direction', 'desc')) === 'asc' ? 'asc' : 'desc';

        switch ($sort) {
            case 'name':
                $catQuery->orderBy('name', $direction);
                break;
            case 'breed':
                $catQuery->orderBy('breed', $direction);
                break;
            case 'gender':
                $catQuery->orderBy('gender', $direction);
                break;
            case 'dob':
            case 'date_of_birth':
                $catQuery->orderBy('date_of_birth', $direction);
                break;
            case 'status':
                $catQuery->orderBy('status', $direction);
                break;
            case 'created_at':
            default:
                $catQuery->orderBy('created_at', $direction);
                break;
        }

        $cats = $catQuery->get();
        $catIds = $cats->pluck('id');
        $appointments = $catIds->isNotEmpty()
            ? Appointment::whereIn('cat_id', $catIds)
                ->with(['cat.photos', 'medicalRecord.primaryDiagnosis', 'medicalRecord.doctor'])
                ->latest()
                ->take(10)
                ->get()
            : collect();

        $activeEvents = \App\Models\Event::where('status', 'active')->orderBy('date', 'asc')->get();
        $masterWilayahs = MasterWilayah::getActiveList();
        $masterBreeds = MasterBreed::getAllBreedNames();

        return view('member.dashboard', compact('cats', 'appointments', 'activeEvents', 'masterWilayahs', 'masterBreeds', 'sort', 'direction', 'statusFilter'));
    }

    /**
     * Store a new cat profile (for Member).
     */
    public function storeCat(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'breed' => 'required|string|max:255',
            'breed_custom' => 'nullable|string|max:255|required_if:breed,Lainnya',
            'gender' => 'required|in:male,female',
            'status' => 'nullable|in:alive,deceased,hidup,mati',
            'date_of_birth' => 'required|date|before_or_equal:today',
            'wilayah_code' => 'nullable|string|max:10',
            'color' => 'nullable|string|max:100',
            'photo' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:20480',
            'photo_cam' => 'nullable|string',
            'photos.*' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:20480',
            'photos_cam.*' => 'nullable|string',
            'photo_labels.*' => 'nullable|string|max:255',
            'gallery_photos.*' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:20480',
            'primary_photo_index' => 'nullable|integer',
            'biometric_type' => 'nullable|in:none,paw,nose,both',
            'biometric_photo' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:20480',
            'biometric_photo_cam' => 'nullable|string',
            'biometric_code' => 'nullable|string|max:255',
            'allergies' => 'nullable|string',
            'vaccine_history' => 'nullable|string',
            'notes' => 'nullable|string',
        ]);

        try {
            DB::beginTransaction();

            $photoPath = null;
            $mainPhotoInput = $request->file('photo') ?: $request->input('photo_cam');
            if ($mainPhotoInput) {
                $photoPath = $this->compressAndStorePhoto($mainPhotoInput);
            }

            $biometricPhotoPath = null;
            $biometricInput = $request->file('biometric_photo') ?: $request->input('biometric_photo_cam');
            if ($biometricInput) {
                $biometricPhotoPath = $this->compressAndStorePhoto($biometricInput, 'biometrics');
            }

            $wilayahCode = $request->wilayah_code ?: '34';

            // Process breed and auto-register if custom/new
            $finalBreed = trim($request->breed === 'Lainnya' ? ($request->breed_custom ?: 'Lainnya') : $request->breed);
            MasterBreed::registerBreedIfNotExists($finalBreed);

            // Anti-double submission safeguard: check if identical cat was registered within the last 15 seconds
            $duplicateCat = Cat::where('user_id', Auth::id())
                ->where('name', $request->name)
                ->where('date_of_birth', $request->date_of_birth)
                ->where('gender', $request->gender)
                ->where('created_at', '>=', now()->subSeconds(15))
                ->first();

            if ($duplicateCat) {
                DB::commit();
                return redirect()->route('dashboard')->with('success', 'Profil kucing berhasil dibuat.');
            }

            $cat = Cat::create([
                'user_id' => Auth::id(),
                'name' => $request->name,
                'breed' => $finalBreed,
                'gender' => $request->gender,
                'status' => in_array($request->status, ['deceased', 'mati']) ? 'deceased' : 'alive',
                'date_of_birth' => $request->date_of_birth,
                'wilayah_code' => $wilayahCode,
                'color' => $request->color,
                'photo_path' => $photoPath,
                'biometric_type' => $request->biometric_type ?? 'none',
                'biometric_photo_path' => $biometricPhotoPath,
                'biometric_code' => $request->biometric_code,
                'allergies' => $request->allergies,
                'vaccine_history' => $request->vaccine_history,
                'notes' => $request->notes,
            ]);

            if ($photoPath) {
                CatPhoto::create([
                    'cat_id' => $cat->id,
                    'photo_path' => $photoPath,
                    'label' => 'Tampak Depan',
                    'is_primary' => true,
                ]);
            }

            $uploadedPhotos = $request->file('photos', []);
            $cameraPhotos = $request->input('photos_cam', []);
            $allPhotoKeys = array_unique(array_merge(array_keys($uploadedPhotos), array_keys($cameraPhotos)));

            if (!empty($allPhotoKeys)) {
                $labels = $request->input('photo_labels', []);
                $primaryIdx = (int) $request->input('primary_photo_index', -1);

                foreach ($allPhotoKeys as $index) {
                    $rawFile = $uploadedPhotos[$index] ?? ($cameraPhotos[$index] ?? null);
                    if (!$rawFile) continue;

                    $savedPath = $this->compressAndStorePhoto($rawFile);
                    $label = isset($labels[$index]) && !empty($labels[$index]) ? $labels[$index] : 'Foto ' . ($index + 1);
                    $isPrimary = ($index === $primaryIdx) || (!$photoPath && $index === 0);

                    if ($isPrimary && $photoPath) {
                        CatPhoto::where('cat_id', $cat->id)->update(['is_primary' => false]);
                        $cat->update(['photo_path' => $savedPath]);
                    }

                    CatPhoto::create([
                        'cat_id' => $cat->id,
                        'photo_path' => $savedPath,
                        'label' => $label,
                        'is_primary' => $isPrimary,
                    ]);
                }
            }

            // Batch upload for additional gallery photos
            if ($request->hasFile('gallery_photos')) {
                $gCount = CatPhoto::where('cat_id', $cat->id)->count();
                foreach ($request->file('gallery_photos') as $gFile) {
                    if (!$gFile || !$gFile->isValid()) continue;
                    $gCount++;
                    $gSavedPath = $this->compressAndStorePhoto($gFile);
                    CatPhoto::create([
                        'cat_id' => $cat->id,
                        'photo_path' => $gSavedPath,
                        'label' => 'Galeri Foto #' . $gCount,
                        'is_primary' => false,
                    ]);
                }
            }

            DB::commit();

            return redirect()->route('dashboard')
                ->with('cat_registered', true)
                ->with('registered_cat_name', $cat->name)
                ->with('success', 'Profil kucing ' . $cat->name . ' berhasil dibuat.');
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error('Gagal mendaftarkan kucing: ' . $e->getMessage(), ['trace' => $e->getTraceAsString()]);
            return redirect()->back()
                ->withInput()
                ->with('error', 'Gagal mendaftarkan kucing: ' . $e->getMessage());
        }
    }

    /**
     * Show the edit cat profile form (for Member).
     */
    public function editCat(Cat $cat)
    {
        /** @var \App\Models\User $user */
        $user = Auth::user();
        if (!$cat->canBeEditedBy($user)) {
            abort(403, 'Anda tidak memiliki hak akses untuk mengubah profil kucing ini.');
        }

        $cat->load(['photos', 'wilayah']);
        $masterWilayahs = MasterWilayah::getActiveList();
        $masterBreeds = MasterBreed::getAllBreedNames();

        return view('member.edit-cat', compact('cat', 'masterWilayahs', 'masterBreeds'));
    }

    /**
     * Update the cat profile (for Member/Verifikator/Admin).
     */
    public function updateCat(Request $request, Cat $cat)
    {
        /** @var \App\Models\User $user */
        $user = Auth::user();
        if (!$cat->canBeEditedBy($user)) {
            abort(403, 'Anda tidak memiliki hak akses untuk mengubah profil kucing ini.');
        }

        $request->validate([
            'name' => 'required|string|max:255',
            'breed' => 'required|string|max:255',
            'breed_custom' => 'nullable|string|max:255|required_if:breed,Lainnya',
            'gender' => 'required|in:male,female',
            'status' => 'nullable|in:alive,deceased,hidup,mati',
            'date_of_birth' => 'required|date|before_or_equal:today',
            'wilayah_code' => 'nullable|string|max:10',
            'color' => 'nullable|string|max:100',
            'photo' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:20480',
            'photo_cam' => 'nullable|string',
            'photos.*' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:20480',
            'photos_cam.*' => 'nullable|string',
            'photo_labels.*' => 'nullable|string|max:255',
            'gallery_photos.*' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:20480',
            'biometric_type' => 'nullable|in:none,paw,nose,both',
            'biometric_photo' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:20480',
            'biometric_photo_cam' => 'nullable|string',
            'biometric_code' => 'nullable|string|max:255',
            'allergies' => 'nullable|string',
            'vaccine_history' => 'nullable|string',
            'notes' => 'nullable|string',
        ]);

        try {
            DB::beginTransaction();

            $finalBreed = trim($request->breed === 'Lainnya' ? ($request->breed_custom ?: 'Lainnya') : $request->breed);
            MasterBreed::registerBreedIfNotExists($finalBreed);

            $photoPath = $cat->photo_path;
            $mainPhotoInput = $request->file('photo') ?: $request->input('photo_cam');
            if ($mainPhotoInput) {
                if ($cat->photo_path && \Illuminate\Support\Facades\Storage::disk('public')->exists($cat->photo_path)) {
                    \Illuminate\Support\Facades\Storage::disk('public')->delete($cat->photo_path);
                }
                $photoPath = $this->compressAndStorePhoto($mainPhotoInput);

                CatPhoto::where('cat_id', $cat->id)->update(['is_primary' => false]);
                CatPhoto::create([
                    'cat_id' => $cat->id,
                    'photo_path' => $photoPath,
                    'label' => 'Tampak Depan',
                    'is_primary' => true,
                ]);
            }

            $biometricPhotoPath = $cat->biometric_photo_path;
            $biometricInput = $request->file('biometric_photo') ?: $request->input('biometric_photo_cam');
            if ($biometricInput) {
                if ($cat->biometric_photo_path && \Illuminate\Support\Facades\Storage::disk('public')->exists($cat->biometric_photo_path)) {
                    \Illuminate\Support\Facades\Storage::disk('public')->delete($cat->biometric_photo_path);
                }
                $biometricPhotoPath = $this->compressAndStorePhoto($biometricInput, 'biometrics');
            }

            $oldWilayah = $cat->wilayah_code;
            $newWilayah = $request->filled('wilayah_code') ? $request->wilayah_code : $oldWilayah;
            $uniqueCode = $cat->unique_code;

            // Only update uniqueCode if the cat was already verified / assigned a unique_code and wilayah changed
            if (!empty($uniqueCode) && !empty($newWilayah) && $oldWilayah !== $newWilayah) {
                $parts = explode('.', $uniqueCode);
                $existingSeq = (int) end($parts);
                $uniqueCode = Cat::generateUniqueCode($newWilayah, $existingSeq);
            }

            $oldStatus = $cat->status;
            $catStatus = $request->filled('status') ? (in_array($request->status, ['deceased', 'mati']) ? 'deceased' : 'alive') : ($cat->status ?: 'alive');

            $cat->update([
                'name' => $request->name,
                'breed' => $finalBreed,
                'gender' => $request->gender,
                'status' => $catStatus,
                'date_of_birth' => $request->date_of_birth,
                'wilayah_code' => $newWilayah,
                'unique_code' => $uniqueCode,
                'color' => $request->color,
                'photo_path' => $photoPath,
                'biometric_type' => $request->biometric_type ?? $cat->biometric_type,
                'biometric_photo_path' => $biometricPhotoPath,
                'biometric_code' => $request->biometric_code ?? $cat->biometric_code,
                'allergies' => $request->allergies,
                'vaccine_history' => $request->vaccine_history,
                'notes' => $request->notes,
            ]);

            $uploadedPhotos = $request->file('photos', []);
            $cameraPhotos = $request->input('photos_cam', []);
            $allPhotoKeys = array_unique(array_merge(array_keys($uploadedPhotos), array_keys($cameraPhotos)));

            if (!empty($allPhotoKeys)) {
                $labels = $request->input('photo_labels', []);

                foreach ($allPhotoKeys as $key) {
                    $rawFile = $uploadedPhotos[$key] ?? ($cameraPhotos[$key] ?? null);
                    if (!$rawFile) continue;

                    $savedPath = $this->compressAndStorePhoto($rawFile);
                    $label = isset($labels[$key]) && !empty($labels[$key]) ? $labels[$key] : 'Foto Kucing';

                    $existingForLabel = CatPhoto::where('cat_id', $cat->id)
                        ->whereRaw('LOWER(label) = ?', [strtolower(trim($label))])
                        ->first();

                    if ($existingForLabel) {
                        if ($existingForLabel->photo_path && \Illuminate\Support\Facades\Storage::disk('public')->exists($existingForLabel->photo_path)) {
                            \Illuminate\Support\Facades\Storage::disk('public')->delete($existingForLabel->photo_path);
                        }
                        $existingForLabel->update([
                            'photo_path' => $savedPath,
                        ]);
                        if ($existingForLabel->is_primary || strtolower(trim($label)) === 'tampak depan') {
                            $cat->update(['photo_path' => $savedPath]);
                        }
                    } else {
                        $hasPrimary = CatPhoto::where('cat_id', $cat->id)->where('is_primary', true)->exists();
                        $isPrimary = (strtolower(trim($label)) === 'tampak depan' && !$hasPrimary) || (!$hasPrimary);

                        CatPhoto::create([
                            'cat_id' => $cat->id,
                            'photo_path' => $savedPath,
                            'label' => $label,
                            'is_primary' => $isPrimary,
                        ]);

                        if ($isPrimary) {
                            $cat->update(['photo_path' => $savedPath]);
                        }
                    }
                }
            }

            // Batch upload for additional gallery photos (Point 1.2)
            if ($request->hasFile('gallery_photos')) {
                $gCount = CatPhoto::where('cat_id', $cat->id)->count();
                foreach ($request->file('gallery_photos') as $gFile) {
                    if (!$gFile || !$gFile->isValid()) continue;
                    $gCount++;
                    $gSavedPath = $this->compressAndStorePhoto($gFile);
                    CatPhoto::create([
                        'cat_id' => $cat->id,
                        'photo_path' => $gSavedPath,
                        'label' => 'Galeri Foto #' . $gCount,
                        'is_primary' => false,
                    ]);
                }
            }

            DB::commit();

            // Tetap di halaman edit kucing (Point 1.1)
            $successMsg = 'Profil kucing berhasil diperbarui.';
            if (in_array($catStatus, ['deceased', 'mati']) && !in_array($oldStatus, ['deceased', 'mati'])) {
                $successMsg = "Profil kucing berhasil diperbarui. Halaman memorial kenangan dan poster belasungkawa untuk {$cat->name} telah aktif.";
            }

            return redirect()->route('cat.edit', $cat->id)->with('success', $successMsg);
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error('Gagal memperbarui data kucing: ' . $e->getMessage(), ['trace' => $e->getTraceAsString()]);
            return redirect()->back()
                ->withInput()
                ->with('error', 'Gagal memperbarui profil kucing: ' . $e->getMessage());
        }
    }

    /**
     * Delete (Soft Delete) cat profile (for Member or Admin).
     */
    public function destroyCat(Cat $cat)
    {
        /** @var \App\Models\User $user */
        $user = Auth::user();
        if (!$cat->canBeDeletedBy($user)) {
            abort(403, 'Anda tidak memiliki hak akses untuk menghapus profil kucing ini.');
        }

        $catName = $cat->name;
        $cat->deleted_by = $user->id;
        $cat->save();
        $cat->delete();

        return redirect()->route('dashboard')->with('success', "Data kucing \"{$catName}\" berhasil dihapus.");
    }

    /**
     * Toggle cat life status (alive / deceased).
     */
    public function toggleCatStatus(Cat $cat)
    {
        /** @var \App\Models\User $user */
        $user = Auth::user();
        if (!$cat->canToggleStatusBy($user)) {
            abort(403, 'Anda tidak memiliki hak akses untuk mengubah status kucing ini.');
        }

        $newStatus = $cat->isAlive() ? 'deceased' : 'alive';
        $cat->update(['status' => $newStatus]);

        $label = $newStatus === 'alive' ? 'Hidup (Aktif)' : 'Mati (Meninggal)';
        $extraMsg = $newStatus === 'deceased' ? ' Halaman memorial dan poster belasungkawa telah aktif.' : '';
        return redirect()->back()->with('success', "Status kucing {$cat->name} berhasil diubah menjadi: {$label}.{$extraMsg}");
    }

    /**
     * Upload an individual photo for cat gallery.
     */
    public function uploadCatPhoto(Request $request, Cat $cat)
    {
        /** @var \App\Models\User $user */
        $user = Auth::user();
        if (!$cat->canManagePhotosBy($user)) {
            abort(403, 'Anda tidak memiliki hak akses untuk menambahkan foto pada kucing ini.');
        }

        $request->validate([
            'photo' => 'required|image|mimes:jpeg,png,jpg,webp|max:20480',
            'label' => 'required|string|max:255',
            'is_primary' => 'nullable|boolean',
        ]);

        $photoPath = $this->compressAndStorePhoto($request->file('photo'));
        $isPrimary = $request->boolean('is_primary');

        if ($isPrimary) {
            CatPhoto::where('cat_id', $cat->id)->update(['is_primary' => false]);
            $cat->update(['photo_path' => $photoPath]);
        } else {
            $hasPrimary = CatPhoto::where('cat_id', $cat->id)->where('is_primary', true)->exists();
            if (!$hasPrimary) {
                $isPrimary = true;
                $cat->update(['photo_path' => $photoPath]);
            }
        }

        CatPhoto::create([
            'cat_id' => $cat->id,
            'photo_path' => $photoPath,
            'label' => $request->label,
            'is_primary' => $isPrimary,
        ]);

        return redirect()->back()->with('success', 'Foto kucing berhasil ditambahkan ke galeri.');
    }

    /**
     * Set a photo as primary for KTAM.
     */
    public function setPrimaryPhoto(CatPhoto $photo)
    {
        /** @var \App\Models\User $user */
        $user = Auth::user();
        $cat = $photo->cat;
        if (!$cat || !$cat->canManagePhotosBy($user)) {
            abort(403, 'Anda tidak memiliki hak akses untuk mengatur foto utama kucing ini.');
        }

        CatPhoto::where('cat_id', $cat->id)->update(['is_primary' => false]);
        $photo->update(['is_primary' => true]);

        $cat->update(['photo_path' => $photo->photo_path]);

        return redirect()->back()->with('success', 'Foto utama KTAM berhasil diperbarui.');
    }

    /**
     * Delete a photo from cat gallery.
     */
    public function deletePhoto(CatPhoto $photo)
    {
        /** @var \App\Models\User $user */
        $user = Auth::user();
        $cat = $photo->cat;
        if (!$cat || !$cat->canManagePhotosBy($user)) {
            abort(403, 'Anda tidak memiliki hak akses untuk menghapus foto kucing ini.');
        }

        $wasPrimary = $photo->is_primary;

        if ($photo->photo_path) {
            \Illuminate\Support\Facades\Storage::disk('public')->delete($photo->photo_path);
        }

        $photo->delete();

        if ($wasPrimary) {
            $nextPrimary = CatPhoto::where('cat_id', $cat->id)->first();
            if ($nextPrimary) {
                $nextPrimary->update(['is_primary' => true]);
                $cat->update(['photo_path' => $nextPrimary->photo_path]);
            } else {
                $cat->update(['photo_path' => null]);
            }
        }

        return redirect()->back()->with('success', 'Foto berhasil dihapus.');
    }

    /**
     * Book a health checkup appointment (for Member).
     */
    public function storeAppointment(Request $request)
    {
        if (!AppSetting::isEnabled('enable_appointments', true)) {
            return redirect()->back()->with('error', 'Fitur janji temu pemeriksaan sedang dinonaktifkan oleh administrator.');
        }

        $request->validate([
            'cat_id' => 'required|exists:cats,id',
            'date' => 'required|date|after_or_equal:today',
            'time_slot' => 'required|string|max:255',
            'notes' => 'nullable|string',
        ]);

        $cat = Cat::findOrFail($request->cat_id);
        if ((int) $cat->user_id !== (int) Auth::id()) {
            abort(403, 'Anda hanya dapat membuat janji temu untuk kucing milik Anda sendiri.');
        }

        // Anti-double submission safeguard for appointments
        $duplicateApp = Appointment::where('cat_id', $request->cat_id)
            ->where('date', $request->date)
            ->where('time_slot', $request->time_slot)
            ->where('created_at', '>=', now()->subSeconds(15))
            ->first();

        if ($duplicateApp) {
            return redirect()->route('dashboard')->with('success', 'Jadwal pemeriksaan berhasil dibuat.');
        }

        Appointment::create([
            'cat_id' => $request->cat_id,
            'date' => $request->date,
            'time_slot' => $request->time_slot,
            'status' => 'scheduled',
            'notes' => $request->notes,
        ]);

        return redirect()->route('dashboard')->with('success', 'Jadwal pemeriksaan berhasil dibuat.');
    }

    /**
     * Store clinical check-up (for Dokter).
     * Dokter only records medical findings. KTAM is issued separately via Admin verification.
     */
    public function storeCheckup(Request $request, Appointment $appointment)
    {
        // Safeguard against duplicate submissions
        if ($appointment->status === 'completed' || MedicalRecord::where('appointment_id', $appointment->id)->exists()) {
            return redirect()->route('dashboard')->with('success', 'Rekam medis berhasil disimpan. Data kucing masuk ke antrian Verifikasi Admin untuk penerbitan KTAM.');
        }

        $request->validate([
            'weight' => 'required|numeric|min:0',
            'temperature' => 'required|numeric|min:0',
            'general_condition' => 'required|string|max:255',
            'deworming_given' => 'nullable|boolean',
            'anti_flea_given' => 'nullable|boolean',
            'supplement_given' => 'nullable|boolean',
            'treatment_notes' => 'nullable|string',
            'recommendation' => 'nullable|string',
        ]);

        MedicalRecord::create([
            'appointment_id' => $appointment->id,
            'cat_id' => $appointment->cat_id,
            'vet_id' => Auth::id(),
            'weight' => $request->weight,
            'temperature' => $request->temperature,
            'general_condition' => $request->general_condition,
            'deworming_given' => $request->has('deworming_given'),
            'anti_flea_given' => $request->has('anti_flea_given'),
            'supplement_given' => $request->has('supplement_given'),
            'treatment_notes' => $request->treatment_notes,
            'recommendation' => $request->recommendation,
        ]);

        $appointment->update(['status' => 'completed']);

        return redirect()->route('dashboard')->with('success', 'Rekam medis berhasil disimpan. Data kucing masuk ke antrian Verifikasi Admin untuk penerbitan KTAM.');
    }

    /**
     * Verify cat data & issue KTAM Card (for Verifikator, Admin, & Superadmin).
     */
    public function verifyAndIssueKtam(Request $request, Cat $cat, KtamService $ktamService)
    {
        /** @var \App\Models\User $user */
        $user = Auth::user();
        if (!in_array($user->getActiveRole(), ['verifikator', 'admin', 'superadmin'])) {
            abort(403, 'Akses verifikasi hanya untuk staf Verifikator dan Administrator.');
        }

        $card = $ktamService->issueCard($cat, $user->id);

        return redirect()->back()->with('success', 'Kartu KTAM (' . $card->ktam_number . ') berhasil diverifikasi & diterbitkan.');
    }

    /**
     * Download digital KTAM Card as PDF.
     */
    public function downloadKtam(Cat $cat)
    {
        /** @var \App\Models\User $user */
        $user = Auth::user();
        if (!$cat->canAccessKtamBy($user)) {
            abort(403, 'Anda tidak memiliki hak akses untuk mengunduh kartu KTAM kucing ini.');
        }

        $cat->load(['photos', 'owner', 'wilayah']);
        $card = $cat->ktamCard;
        if (!$card) {
            return redirect()->route('dashboard')->with('error', 'Kucing ini belum memiliki kartu KTAM.');
        }

        $pdf = Pdf::loadView('pdf.ktam', compact('card', 'cat'));
        $pdf->setPaper([0, 0, 243.78, 153.07], 'portrait');
        
        return $pdf->stream('ktam_' . str_replace(' ', '_', strtolower($cat->name)) . '.pdf');
    }

    /**
     * Preview Draft KTAM.
     */
    public function previewKtam(Cat $cat)
    {
        /** @var \App\Models\User $user */
        $user = Auth::user();
        if (!$cat->canAccessKtamBy($user)) {
            abort(403, 'Anda tidak memiliki hak akses untuk melihat pratinjau kartu KTAM kucing ini.');
        }

        $cat->load(['photos', 'owner', 'wilayah']);

        $card = $cat->ktamCard;
        if (!$card) {
            $card = new \stdClass();
            $card->ktam_number = $cat->unique_code ?? 'DRAFT (Belum Terverifikasi)';
            $card->qr_code_payload = asset('images/logo-muhammadiyah.svg'); 
        }

        $isDraft = true;

        return view('pdf.ktam', compact('card', 'cat', 'isDraft'));
    }

    /**
     * Fast check-in (for Volunteer).
     */
    public function checkInAppointment(Appointment $appointment)
    {
        $appointment->update(['status' => 'checked_in']);
        return redirect()->route('dashboard')->with('success', 'Check-in berhasil. Kucing masuk ke antrian dokter.');
    }

    /**
     * Register a new member & cat at location (for Volunteer/Admin).
     */
    public function quickRegister(Request $request)
    {
        $request->validate([
            'owner_name' => 'required|string|max:255',
            'owner_email' => 'required|email|max:255',
            'owner_phone' => 'required|string|max:255',
            'owner_nbm' => 'nullable|string|max:255',
            'cat_name' => 'required|string|max:255',
            'cat_breed' => 'nullable|string|max:255',
            'cat_breed_custom' => 'nullable|string|max:255|required_if:cat_breed,Lainnya',
            'cat_gender' => 'required|in:male,female',
            'cat_dob' => 'nullable|date|before_or_equal:today',
            'wilayah_code' => 'nullable|string|max:10',
            'color' => 'nullable|string|max:100',
            'photo' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:5120',
            'biometric_type' => 'nullable|in:none,paw,nose,both',
            'biometric_photo' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:5120',
            'biometric_code' => 'nullable|string|max:255',
        ]);

        $finalBreed = trim($request->cat_breed === 'Lainnya' ? ($request->cat_breed_custom ?: 'Lainnya') : ($request->cat_breed ?: 'Domestik'));
        if (empty($finalBreed)) {
            $finalBreed = 'Domestik';
        }
        MasterBreed::registerBreedIfNotExists($finalBreed);

        $normalizedEmail = strtolower(trim($request->owner_email));
        $owner = User::where('email', $normalizedEmail)->first();
        $isNewOwner = false;

        if (!$owner) {
            $owner = User::create([
                'name' => trim($request->owner_name),
                'email' => $normalizedEmail,
                'password' => bcrypt('kucingmu123'),
                'phone' => trim($request->owner_phone),
                'role' => 'member',
                'muhammadiyah_id' => $request->owner_nbm ? User::formatNbm($request->owner_nbm) : null,
            ]);
            $isNewOwner = true;
        } else {
            $updates = [];
            if ($request->filled('owner_phone') && empty($owner->phone)) {
                $updates['phone'] = trim($request->owner_phone);
            }
            if ($request->filled('owner_nbm') && empty($owner->muhammadiyah_id)) {
                $updates['muhammadiyah_id'] = User::formatNbm($request->owner_nbm);
            }
            if (!empty($updates)) {
                $owner->update($updates);
            }
        }

        $photoPath = null;
        if ($request->hasFile('photo')) {
            $file = $request->file('photo');
            $photoPath = $this->compressAndStorePhoto($file);
        }

        $biometricPhotoPath = null;
        if ($request->hasFile('biometric_photo')) {
            $file = $request->file('biometric_photo');
            $biometricPhotoPath = $this->compressAndStorePhoto($file, 'biometrics');
        }

        $catDob = $request->cat_dob ?: Carbon::today()->format('Y-m-d');

        $cat = Cat::create([
            'user_id' => $owner->id,
            'name' => trim($request->cat_name),
            'breed' => $finalBreed,
            'gender' => $request->cat_gender,
            'status' => 'alive',
            'date_of_birth' => $catDob,
            'wilayah_code' => $request->filled('wilayah_code') ? $request->wilayah_code : null,
            'color' => $request->color,
            'photo_path' => $photoPath,
            'biometric_type' => $request->biometric_type ?? 'none',
            'biometric_photo_path' => $biometricPhotoPath,
            'biometric_code' => $request->biometric_code,
        ]);

        if ($photoPath) {
            CatPhoto::create([
                'cat_id' => $cat->id,
                'photo_path' => $photoPath,
                'label' => 'Tampak Depan',
                'is_primary' => true,
            ]);
        }

        Appointment::create([
            'cat_id' => $cat->id,
            'date' => Carbon::today(),
            'time_slot' => 'On-site Registration',
            'status' => 'checked_in',
            'notes' => 'Registrasi langsung di lokasi event.',
        ]);

        // Send registration email notification to member (identical to self-registration)
        try {
            Mail::to($owner->email)->send(new RegistrationSuccessMail(
                $owner,
                $isNewOwner ? 'kucingmu123' : null,
                $cat->name
            ));
        } catch (\Throwable $e) {
            Log::warning('Gagal mengirim email pendaftaran relawan (online): ' . $e->getMessage());
        }

        return redirect()->route('dashboard')->with([
            'success' => 'Registrasi berhasil! Kucing langsung masuk ke antrian periksa dokter hari ini.',
            'registration_summary' => [
                'is_new_member' => $isNewOwner,
                'owner_name' => $owner->name,
                'owner_email' => $owner->email,
                'owner_phone' => $owner->phone,
                'cat_name' => $cat->name,
                'cat_code' => $cat->unique_code ?: 'Menunggu Verifikasi Admin',
                'cat_breed' => $cat->breed,
                'cat_gender' => $cat->gender === 'male' ? 'Jantan' : 'Betina',
                'cat_dob' => $cat->date_of_birth ? $cat->date_of_birth->format('d/m/Y') : '-',
                'default_password' => 'kucingmu123',
            ]
        ]);
    }

    /**
     * KTAM Verification Page (Public scan landing).
     */
    public function verifyKtam($number)
    {
        $card = KtamCard::where('ktam_number', $number)
            ->orWhereHas('cat', function($q) use ($number) {
                $q->withTrashed()->where('unique_code', $number);
            })
            ->with('verifier')
            ->first();

        if (!$card) {
            $cat = Cat::withTrashed()->where('unique_code', $number)->whereNotNull('unique_code')->first();
            if (!$cat) {
                abort(404, 'Data Kucing atau NIAKuMu tidak ditemukan atau belum diverifikasi oleh admin.');
            }
            $card = $cat->ktamCard ?? new KtamCard([
                'ktam_number' => $cat->unique_code,
                'issue_date' => $cat->created_at,
            ]);
        } else {
            $cat = $card->cat; // Using withTrashed relation defined on KtamCard
        }

        if ($cat) {
            $cat->loadMissing(['owner', 'photos', 'wilayah', 'deleter']);
        } else if ($card && $card->cat_id) {
            $cat = Cat::withTrashed()->with(['owner', 'photos', 'wilayah', 'deleter'])->find($card->cat_id);
        }

        if (!$cat) {
            abort(404, 'Data Kucing atau KTAM tidak ditemukan.');
        }

        $isDeleted = $cat->trashed();
        $deletedByName = '-';
        $deletedAtFormatted = '-';

        if ($isDeleted) {
            $deleter = $cat->deleter;
            if ($deleter) {
                $roleLabel = match(strtolower($deleter->role ?? '')) {
                    'admin' => 'Admin',
                    'superadmin' => 'Superadmin',
                    'member' => 'Pemilik',
                    default => ucfirst($deleter->role ?? 'Pengguna')
                };
                $deletedByName = $deleter->name . ' (' . $roleLabel . ')';
            } else {
                $deletedByName = 'Administrator / Pemilik';
            }
            $deletedAtFormatted = $cat->deleted_at ? $cat->deleted_at->translatedFormat('d F Y, H:i') . ' WIB' : '-';
        }

        $records = $isDeleted ? collect([]) : MedicalRecord::where('cat_id', $cat->id)->with('vet')->latest()->get();

        return view('ktam-verify', compact('card', 'cat', 'records', 'isDeleted', 'deletedByName', 'deletedAtFormatted'));
    }

    /**
     * Export all data to CSV format (for Admin).
     */
    public function exportData()
    {
        if (!Auth::user()->isAdmin()) {
            abort(403);
        }

        $headers = [
            "Content-type"        => "text/csv",
            "Content-Disposition" => "attachment; filename=kucingmu_database_export.csv",
            "Pragma"              => "no-cache",
            "Cache-Control"       => "must-revalidate, post-check=0, pre-check=0",
            "Expires"             => "0"
        ];

        $cards = KtamCard::whereHas('cat')->with(['cat.owner', 'verifier'])->get();

        $callback = function() use($cards) {
            $file = fopen('php://output', 'w');
            fputcsv($file, ['KTAM Number', 'Cat Name', 'Breed', 'Gender', 'Biometric Type', 'Owner Name', 'Owner NBM', 'Owner Phone', 'Issue Date', 'Verified By']);

            foreach ($cards as $card) {
                fputcsv($file, [
                    $card->ktam_number,
                    $card->cat->name,
                    $card->cat->breed,
                    $card->cat->gender,
                    strtoupper($card->cat->biometric_type ?? 'NONE'),
                    $card->cat->owner->name,
                    $card->cat->owner->muhammadiyah_id ?? '-',
                    $card->cat->owner->phone ?? '-',
                    $card->issue_date->format('Y-m-d'),
                    $card->verifier->name ?? 'System/Admin',
                ]);
            }

            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }

    /**
     * Synchronize offline registration and checkup queue (for Volunteer).
     */
    public function syncOffline(Request $request)
    {
        $rawEntries = $request->input('entries', $request->input('items', []));
        $request->merge(['entries' => $rawEntries]);

        $request->validate([
            'entries' => 'required|array',
            'entries.*.owner_name' => 'required|string',
            'entries.*.owner_email' => 'required|email',
            'entries.*.owner_phone' => 'required|string',
            'entries.*.owner_nbm' => 'nullable|string',
            'entries.*.cat_name' => 'required|string',
            'entries.*.cat_breed' => 'nullable|string',
            'entries.*.cat_gender' => 'required|in:male,female',
            'entries.*.cat_dob' => 'nullable|date|before_or_equal:today',
        ]);

        $syncedCount = 0;
        foreach ($request->entries as $entry) {
            $normalizedEmail = strtolower(trim($entry['owner_email']));
            $owner = User::where('email', $normalizedEmail)->first();
            $isNewOwner = false;
            if (!$owner) {
                $owner = User::create([
                    'name' => trim($entry['owner_name']),
                    'email' => $normalizedEmail,
                    'password' => bcrypt('kucingmu123'),
                    'phone' => trim($entry['owner_phone']),
                    'role' => 'member',
                    'muhammadiyah_id' => !empty($entry['owner_nbm']) ? User::formatNbm($entry['owner_nbm']) : null,
                ]);
                $isNewOwner = true;
            } else {
                $updates = [];
                if (!empty($entry['owner_phone']) && empty($owner->phone)) {
                    $updates['phone'] = trim($entry['owner_phone']);
                }
                if (!empty($entry['owner_nbm']) && empty($owner->muhammadiyah_id)) {
                    $updates['muhammadiyah_id'] = User::formatNbm($entry['owner_nbm']);
                }
                if (!empty($updates)) {
                    $owner->update($updates);
                }
            }

            $rawBreed = trim($entry['cat_breed'] ?? 'Domestik');
            if (empty($rawBreed)) {
                $rawBreed = 'Domestik';
            }
            MasterBreed::registerBreedIfNotExists($rawBreed);

            $dob = !empty($entry['cat_dob']) ? $entry['cat_dob'] : Carbon::today()->format('Y-m-d');

            $cat = Cat::create([
                'user_id' => $owner->id,
                'name' => trim($entry['cat_name']),
                'breed' => $rawBreed,
                'gender' => $entry['cat_gender'],
                'date_of_birth' => $dob,
                'wilayah_code' => !empty($entry['wilayah_code']) ? $entry['wilayah_code'] : null,
            ]);

            Appointment::create([
                'cat_id' => $cat->id,
                'date' => Carbon::today(),
                'time_slot' => 'Offline Field Mode',
                'status' => 'checked_in',
                'notes' => 'Disinkronkan dari antrian offline lapangan.',
            ]);

            // Send registration email notification to member (identical to self-registration)
            try {
                Mail::to($owner->email)->send(new RegistrationSuccessMail(
                    $owner,
                    $isNewOwner ? 'kucingmu123' : null,
                    $cat->name
                ));
            } catch (\Throwable $e) {
                Log::warning('Gagal mengirim email pendaftaran relawan (offline): ' . $e->getMessage());
            }

            $syncedCount++;
        }

        return response()->json([
            'success' => true,
            'message' => $syncedCount . ' data antrian offline berhasil disinkronkan.',
        ]);
    }

    /**
     * Compress and store an uploaded photo using ImageCompressionService (guaranteed <= 200KB).
     *
     * @param mixed $file \Illuminate\Http\UploadedFile|string
     * @param string $dir
     * @return string The relative storage path (e.g. 'cats/xxxxx.jpg')
     */
    private function compressAndStorePhoto($file, string $dir = 'cats'): string
    {
        $savedPath = ImageCompressionService::compressAndStore($file, $dir, 'public', 200);

        if (!$savedPath) {
            throw new \RuntimeException('Gagal mengompres dan menyimpan file foto.');
        }

        return $savedPath;
    }
}
