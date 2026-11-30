<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Masuk Ruang Klinik | VetMu by KucingMu</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet"
        href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Outfit:wght@500;600;700;800&display=swap">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>

<body class="bg-slate-50 font-sans antialiased text-slate-800 min-h-screen flex items-center justify-center p-4">
    <div class="w-full max-w-md bg-white rounded-2xl border border-slate-200 shadow-sm p-6 sm:p-8 space-y-6">
        <div class="space-y-2">
            <a href="{{ route('vetmu.landing') }}" class="inline-flex items-center gap-2 text-teal-900">
                <div class="w-8 h-8 rounded-lg bg-teal-800 text-white font-outfit font-extrabold text-xs flex items-center justify-center">VM</div>
                <span class="font-outfit font-bold text-base">VetMu by KucingMu</span>
            </a>
            <h1 class="font-outfit text-2xl font-bold text-slate-900">Masuk ke Ruang Klinik</h1>
            <p class="text-xs sm:text-sm text-slate-600">Gunakan akun Owner Klinik, Dokter Hewan, atau Tenaga Farmasi klinik Anda.</p>
        </div>

        @if($errors->any())
            <div class="p-3.5 rounded-xl bg-rose-50 border border-rose-200 text-xs text-rose-900">
                {{ $errors->first() }}
            </div>
        @endif

        <form method="POST" action="{{ route('vetmu.login.store') }}" class="space-y-4">
            @csrf
            <div>
                <label for="email" class="form-label">Email Akun</label>
                <input id="email" type="email" name="email" value="{{ old('email') }}" required autofocus class="form-input">
            </div>

            <div>
                <label for="password" class="form-label">Kata Sandi</label>
                <input id="password" type="password" name="password" required class="form-input">
            </div>

            <label class="flex items-center gap-2 text-xs text-slate-700 cursor-pointer">
                <input type="checkbox" name="remember" class="rounded text-teal-700 focus:ring-teal-600">
                <span>Ingat sesi saya</span>
            </label>

            <button type="submit" class="button-primary w-full min-h-[46px] text-sm">
                Masuk Ruang Klinik
            </button>
        </form>

        <div class="pt-4 border-t border-slate-200 text-xs text-slate-600 flex items-center justify-between">
            <a href="{{ route('vetmu.register') }}" class="font-bold text-teal-800 hover:underline">Daftarkan Klinik Baru</a>
            <a href="{{ route('vetmu.landing') }}" class="hover:underline">Kembali ke Beranda VetMu</a>
        </div>
    </div>
</body>

</html>
