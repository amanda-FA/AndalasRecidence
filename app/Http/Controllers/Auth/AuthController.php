<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Models\JenisClient;
use App\Models\Pengguna;
use App\Models\PeriodePendaftaran;
use App\Models\Role;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class AuthController extends Controller
{
    public function home(Request $request)
    {
        if (! $request->user()) {
            return redirect()->route('login');
        }

        $path = $this->redirectPathForUser($request->user());

        return redirect($path);
    }

    // Menampilkan halaman login
    public function showLogin()
    {
        return view('auth.login');
    }

    // Memproses login
    public function login(Request $request)
    {
        $credentials = $request->validate([
            'email' => ['required'],
            'password' => ['required'],
        ]);

        // Dukung login menggunakan email ataupun username
        $loginField = filter_var($credentials['email'], FILTER_VALIDATE_EMAIL) ? 'email' : 'username';

        $authAttempt = [
            $loginField => $credentials['email'],
            'password' => $credentials['password'],
            'status_aktif' => 1,
        ];

        // Tabel pengguna pada skema ERD tidak memiliki kolom remember_token
        if (! Auth::attempt($authAttempt, false)) {
            return back()
                ->withErrors([
                    'email' => 'Email/Username atau password salah.',
                ])
                ->onlyInput('email');
        }

        $request->session()->regenerate();

        return redirect()->intended($this->redirectPathForUser($request->user()));
    }

    /**
     * Tentukan tujuan redirect awal berdasarkan role pengguna.
     */
    private function redirectPathForUser(Pengguna $user): string
    {
        if ($user->hasRole('Pimpinan')) {
            return route('dashboard.okupansi');
        }

        if ($user->hasRole('Fasilitator')) {
            return route('gedung.index');
        }

        if ($user->hasRole('Client')) {
            return route('pendaftaran.create');
        }

        if ($user->hasRole('Admin Layanan')) {
            return route('periode.index');
        }

        if ($user->hasRole('Teknisi')) {
            return route('teknisi.kerusakan.index');
        }

        if ($user->hasRole(['GO', 'General Officer'])) {
            return route('go.dashboard');
        }

        return '/';
    }

    // Menampilkan halaman registrasi
    public function showRegister()
    {
        $disabledCategories = collect(JenisClient::PERIOD_REQUIRED_CATEGORIES)
            ->filter(fn (string $category) => ! PeriodePendaftaran::hasOpenPeriodForCategory($category))
            ->values()
            ->all();

        return view('auth.register', [
            'disabledCategories' => $disabledCategories,
            'mabaNimPrefixes' => [
                'kipk' => PeriodePendaftaran::expectedMabaNimPrefix('kipk'),
                'reguler' => PeriodePendaftaran::expectedMabaNimPrefix('reguler'),
            ],
        ]);
    }

    // Memproses registrasi
    public function register(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'applicant_category' => ['nullable', Rule::in(array_keys(JenisClient::CATEGORIES))],
            'identity_number' => ['required', 'string', 'max:16', 'regex:/\A[0-9]+\z/'],
            'email' => ['required', 'email', 'max:150', 'unique:pengguna,email'],
            'phone' => ['required', 'string', 'regex:/\A[0-9]{11,13}\z/'],
            'password' => ['required', 'confirmed', Password::defaults()],
        ], [
            'identity_number.regex' => 'NIM / nomor identitas hanya boleh berisi angka (0–9).',
            'identity_number.max' => 'NIM / nomor KTP tidak boleh lebih dari 16 digit.',
            'phone.regex' => 'Nomor WhatsApp harus terdiri dari 11–13 digit angka (0–9).',
            'password.confirmed' => 'Konfirmasi kata sandi tidak cocok.',
        ]);

        $category = $data['applicant_category'] ?? 'reguler';
        if (in_array($category, JenisClient::PERIOD_REQUIRED_CATEGORIES, true)) {
            if (! PeriodePendaftaran::hasOpenPeriodForCategory($category)) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'applicant_category' => 'Periode pendaftaran untuk kategori '.JenisClient::CATEGORIES[$category].' belum dibuka oleh Admin Layanan.',
                ]);
            }

            $identityNumber = (string) ($data['identity_number'] ?? '');
            if (! preg_match('/\A\d{10}\z/', $identityNumber)) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'identity_number' => 'Pendaftar Mahasiswa Baru wajib menggunakan NIM 10 digit angka (tidak diperbolehkan menggunakan NIK KTP).',
                ]);
            }

            $expectedPrefix = PeriodePendaftaran::expectedMabaNimPrefix($category);
            if (! str_starts_with($identityNumber, $expectedPrefix)) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'identity_number' => "NIM Mahasiswa Baru harus diawali {$expectedPrefix} sesuai tahun ajaran yang sedang berlangsung.",
                ]);
            }
        }

        return DB::transaction(function () use ($data, $category) {
            $clientRole = Role::firstOrCreate(['nama_role' => 'Client']);

            // Generate username unik dari bagian depan email
            $baseUsername = strtolower(preg_replace('/[^a-zA-Z0-9_]/', '', explode('@', $data['email'])[0]));
            $username = $baseUsername;
            $counter = 1;
            while (Pengguna::where('username', $username)->exists()) {
                $username = $baseUsername.$counter;
                $counter++;
            }

            $user = Pengguna::create([
                'id_role' => $clientRole->id_role,
                'nama_lengkap' => $data['name'],
                'email' => $data['email'],
                'username' => $username,
                'no_hp' => $data['phone'] ?? null,
                'password' => Hash::make($data['password']),
                'status_aktif' => 1,
            ]);

            if ($category === 'kipk' && filled($data['identity_number'] ?? null)) {
                $openKipkPeriods = PeriodePendaftaran::forCategory('kipk')
                    ->openToday()
                    ->whereHas('kipkRecipients')
                    ->get();

                if ($openKipkPeriods->isNotEmpty() && ! $openKipkPeriods->contains(fn (PeriodePendaftaran $p) => $p->isNimEligibleForKipk($data['identity_number']))) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        'identity_number' => 'Pendaftaran akun KIP-K ditolak: NIM Anda tidak terdaftar sebagai penerima KIP-K pada periode aktif.',
                    ]);
                }
            }
            $categoryLabel = JenisClient::CATEGORIES[$category];
            $jenisClient = JenisClient::firstOrCreate(['jenis' => $categoryLabel]);

            Client::create([
                'id_jenis_client' => $jenisClient->id_jenis_client,
                'id_pengguna' => $user->id_pengguna,
                'nomor_identitas' => $data['identity_number'] ?? null,
                'status_KIPK' => $category === 'kipk',
                'pekerjaan' => $categoryLabel,
            ]);

            return redirect()->route('login')
                ->with('status', 'Akun Client berhasil dibuat! Silakan masuk menggunakan email dan kata sandi Anda.');
        });
    }

    // Memproses logout
    public function logout(Request $request)
    {
        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/login');
    }
}
