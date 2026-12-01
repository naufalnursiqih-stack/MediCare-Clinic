<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\Meidac\MeidacApi;
use App\Services\Meidac\MeidacApiException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class PatientRegisterController extends Controller
{
    /** Nilai pilihan perusahaan di form untuk perusahaan non-MOU (input manual). */
    private const OTHER_COMPANY = 'Lainnya';

    public function __construct(private readonly MeidacApi $api) {}

    /**
     * Form registrasi + daftar perusahaan MOU dari GET /api/v1/public/companies.
     */
    public function create(): Response
    {
        return Inertia::render('auth/register', [
            // Bila backend gagal, dropdown tetap tampil dengan pilihan "Lainnya".
            'companies' => Inertia::defer(fn () => rescue(fn () => $this->api->cachedGet('public/companies')->array(), [], false)),
        ]);
    }

    /**
     * POST /api/v1/patients/register
     */
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'fullName' => ['required', 'string', 'min:3'],
            'nik' => ['required', 'digits:16'],
            'birthPlace' => ['required', 'string'],
            'birthDate' => ['required', 'date', 'before_or_equal:today'],
            'gender' => ['required', 'in:L,P'],
            'nationality' => ['required', 'string'],
            'address' => ['required', 'string', 'min:5'],
            'provinceId' => ['required', 'string'],
            'provinceName' => ['required', 'string'],
            'regencyId' => ['required', 'string'],
            'regencyName' => ['required', 'string'],
            'districtId' => ['required', 'string'],
            'districtName' => ['required', 'string'],
            'villageId' => ['required', 'string'],
            'villageName' => ['required', 'string'],
            'phone' => ['required', 'string'],
            'email' => ['required', 'email'],
            'companySelection' => ['required', 'string'],
            'companyNameOther' => ['required_if:companySelection,'.self::OTHER_COMPANY, 'nullable', 'string'],
            'position' => ['required', 'string'],
            'password' => ['required', 'string', 'min:8'],
            'confirmPassword' => ['required', 'same:password'],
        ]);

        $isOtherCompany = $data['companySelection'] === self::OTHER_COMPANY;

        $payload = [
            ...collect($data)->except(['companySelection', 'companyNameOther'])->all(),
            'companyId' => $isOtherCompany ? null : (int) $data['companySelection'],
            'companyName' => $isOtherCompany ? $data['companyNameOther'] : null,
        ];

        try {
            $response = $this->api->post('patients/register', $payload);
        } catch (MeidacApiException $exception) {
            if ($exception->status === 409 || $exception->status === 422) {
                $errors = $exception->fieldErrors([
                    'companyId' => 'companySelection',
                    'companyName' => 'companyNameOther',
                ]);

                throw ValidationException::withMessages($errors ?: ['form' => $exception->getMessage()]);
            }

            throw $exception;
        }

        Inertia::flash('registration', [
            'message' => $response->message ?: 'Pendaftaran berhasil. Silakan verifikasi email Anda.',
            'verificationUrl' => $this->localVerificationUrl($response->array()),
        ]);

        return to_route('register');
    }

    /**
     * GET /api/v1/auth/patient/verify-email?email=...&token=...
     */
    public function verifyEmail(Request $request): Response
    {
        $email = (string) $request->query('email', '');
        $token = (string) $request->query('token', '');

        try {
            $response = $this->api->get('auth/patient/verify-email', ['email' => $email, 'token' => $token]);
            $result = ['success' => true, 'message' => $response->message ?: 'Email berhasil diverifikasi.'];
        } catch (MeidacApiException $exception) {
            $result = ['success' => false, 'message' => $exception->getMessage()];
        }

        return Inertia::render('auth/verify-email', [...$result, 'email' => $email]);
    }

    /**
     * Backend mengirim link verifikasi (mode pengujian). Bila link berisi `email` & `token`,
     * diarahkan ke halaman verifikasi aplikasi ini agar pasien tetap di portal.
     *
     * @param  array<string, mixed>  $data
     */
    private function localVerificationUrl(array $data): ?string
    {
        $url = $data['verificationUrl'] ?? $data['verification']['url'] ?? null;

        if (! is_string($url)) {
            $token = $data['verificationToken'] ?? $data['verification']['token'] ?? null;
            $email = $data['email'] ?? $data['account']['email'] ?? null;

            return is_string($token) && is_string($email)
                ? route('verify-email', ['email' => $email, 'token' => $token])
                : null;
        }

        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        return isset($query['email'], $query['token'])
            ? route('verify-email', ['email' => $query['email'], 'token' => $query['token']])
            : $url;
    }
}
