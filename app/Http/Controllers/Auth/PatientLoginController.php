<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\PatientLoginIdentity;
use App\Models\TrashedPatient;
use App\Services\Meidac\ApiResponse;
use App\Services\Meidac\LoginResult;
use App\Services\Meidac\MeidacApi;
use App\Services\Meidac\MeidacApiException;
use App\Support\ApiSession;
use App\Support\SafeRedirect;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class PatientLoginController extends Controller
{
    public function __construct(
        private readonly MeidacApi $api,
        private readonly ApiSession $session,
    ) {}

    public function create(): Response|RedirectResponse
    {
        if ($this->session->check('patient')) {
            return to_route('visit.create');
        }

        return Inertia::render('auth/login');
    }

    /**
     * Login dengan NIK atau No. HP. Backend (POST /api/v1/auth/patient/login) hanya menerima email,
     * jadi email akun dicari dulu dari pasangan NIK / No. HP yang dicatat aplikasi ini.
     */
    public function store(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'identifier' => ['required', 'string', 'max:30', 'regex:/^[0-9+\-\s]+$/'],
            'password' => ['required', 'string'],
        ], [
            'identifier.required' => 'Isi NIK atau No. HP.',
            'identifier.regex' => 'Isi NIK (16 angka) atau No. HP, tanpa huruf.',
        ]);

        $emails = PatientLoginIdentity::emailsFor($credentials['identifier']);

        if ($emails === []) {
            throw ValidationException::withMessages([
                'identifier' => 'NIK atau No. HP belum terdaftar di portal. Daftar dulu, atau hubungi Front Office bila Anda sudah pernah didaftarkan di klinik.',
            ]);
        }

        [$response, $login] = $this->attemptLogin($emails, $credentials['password']);

        // Pasien yang sudah dihapus di klinik tidak bisa masuk lagi (akunnya masih ada di backend).
        $patientId = (int) (rescue(fn () => $this->api->withToken($login->token)->get('patients/me')->array()['id'] ?? 0, 0, false));

        if ($patientId > 0 && TrashedPatient::isTrashed($patientId)) {
            rescue(fn () => $this->api->withToken($login->token)->post('auth/patient/logout'), null, false);

            throw ValidationException::withMessages([
                'identifier' => 'Akun ini sudah dihapus dari klinik. Hubungi Front Office.',
            ]);
        }

        $this->session->login('patient', $login->token, [...$login->user, ...$this->sessionProfile($login->token)]);
        Inertia::flash('success', $response->message ?: 'Login berhasil.');

        return SafeRedirect::intended(SafeRedirect::PATIENT, route('visit.create'));
    }

    /**
     * Coba login ke setiap email yang cocok (satu No. HP bisa dipakai beberapa pasien).
     *
     * @param  array<int, string>  $emails
     * @return array{0: ApiResponse, 1: LoginResult}
     */
    private function attemptLogin(array $emails, string $password): array
    {
        $lastError = null;

        foreach ($emails as $email) {
            try {
                $response = $this->api->post('auth/patient/login', ['email' => $email, 'password' => $password]);

                return [$response, LoginResult::fromResponse($response, ['patient', 'account', 'user'])];
            } catch (MeidacApiException $exception) {
                // 401 = password tidak cocok untuk akun ini; coba akun berikutnya dengan No. HP yang sama.
                if (! $exception->isUnauthorized()) {
                    $lastError = $exception;
                }
            }
        }

        throw ValidationException::withMessages([
            'identifier' => $lastError?->getMessage() ?: 'NIK / No. HP atau password salah.',
        ]);
    }

    /**
     * GET /api/v1/auth/patient/me — data sesi resmi dari backend (nama, email, No. RM).
     *
     * @return array<string, mixed>
     */
    private function sessionProfile(string $token): array
    {
        $data = rescue(fn () => $this->api->withToken($token)->get('auth/patient/me')->array(), [], false);

        $profile = is_array($data['patient'] ?? null) ? [...$data, ...$data['patient']] : $data;

        return collect($profile)->only(['id', 'fullName', 'email', 'medicalRecordNumber'])->filter()->all();
    }

    /**
     * POST /api/v1/auth/patient/logout
     */
    public function destroy(): RedirectResponse
    {
        try {
            $this->api->as('patient')->post('auth/patient/logout');
        } catch (MeidacApiException) {
            // Token mungkin sudah kedaluwarsa; sesi lokal tetap dihapus.
        }

        $this->session->logout('patient');
        Inertia::flash('success', 'Anda telah keluar dari Portal Pasien.');

        return to_route('home');
    }
}
