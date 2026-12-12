<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\ArchivedCompany;
use App\Models\PatientLoginIdentity;
use App\Services\Meidac\MeidacApi;
use App\Services\Meidac\MeidacApiException;
use App\Support\ApiSession;
use App\Support\NewPatientsToday;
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
            // Dibuka petugas FO yang login CMS: setelah berhasil langsung lanjut ke Pendaftaran FO.
            'staffMode' => app(ApiSession::class)->check('cms'),
            // Bila backend gagal, dropdown tetap tampil dengan pilihan "Lainnya".
            'companies' => Inertia::defer(fn () => ArchivedCompany::withoutArchived(rescue(fn () => $this->api->cachedGet('public/companies')->array(), [], false))),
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

                // NIK sudah ada di data klinik (didaftarkan FO, data lama, atau pernah dihapus):
                // portal tidak bisa menyambungkan akun ke data itu, jadi arahkan ke Masuk atau Front Office.
                if (str_contains(mb_strtolower($exception->getMessage()), 'nik') && app(ApiSession::class)->check('cms')) {
                    // Petugas FO: pasiennya sudah ada, cukup dicari di Pendaftaran FO.
                    throw ValidationException::withMessages([
                        'nik' => 'NIK ini sudah terdaftar di klinik.',
                        'form' => 'Pasien dengan NIK ini sudah terdaftar. Cari pasien lewat NIK di Pendaftaran FO, tidak perlu didaftarkan ulang. Bila pasien itu sudah dihapus permanen, lepaskan NIK-nya dari halaman Sampah Pasien.',
                    ]);
                }

                if (str_contains(mb_strtolower($exception->getMessage()), 'nik')) {
                    throw ValidationException::withMessages([
                        'nik' => 'NIK ini sudah terdaftar di klinik.',
                        'form' => 'NIK Anda sudah terdaftar di Klinik Klinika Medika Utama. Bila sudah punya akun portal, silakan Masuk (atau gunakan lupa password). Bila belum pernah membuat akun (misalnya didaftarkan langsung di klinik), hubungi Front Office untuk dibuatkan akun portal.',
                    ]);
                }

                throw ValidationException::withMessages($errors ?: ['form' => $exception->getMessage()]);
            }

            throw $exception;
        }

        $patientId = $this->recordForFrontOffice($response->array(), $data);

        // Pasien masuk portal dengan NIK atau No. HP; backend login tetap memakai email ini.
        PatientLoginIdentity::remember($data['email'], $data['nik'], $data['phone'], $patientId);

        // Didaftarkan petugas FO (login CMS): langsung kembali ke Pendaftaran FO dengan pasien ini terpilih.
        if (app(ApiSession::class)->check('cms')) {
            Inertia::flash('success', "{$data['fullName']} berhasil didaftarkan. Pilih tujuan & paket, lalu tanda tangan persetujuan.");

            return to_route('cms.front-office.registration', $patientId ? ['patient' => $patientId] : ['search' => $data['nik']]);
        }

        Inertia::flash('registration', [
            'message' => $response->message ?: 'Pendaftaran berhasil. Silakan verifikasi email Anda.',
            'name' => $data['fullName'],
            // Mode petugas FO: tautan langsung ke Pendaftaran FO dengan pasien ini terpilih.
            'frontOfficeUrl' => app(ApiSession::class)->check('cms')
                ? route('cms.front-office.registration', $patientId ? ['patient' => $patientId] : ['search' => $data['nik']])
                : null,
            // Hanya mode uji coba; di production link dikirim lewat email (lihat config services.meidac).
            'verificationUrl' => config('services.meidac.show_verification_link') ? $this->localVerificationUrl($response->array()) : null,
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

    /**
     * Pasien yang didaftarkan lewat /register (oleh pasien sendiri atau FO) tampil di
     * Pendaftaran FO sebagai "Pasien baru hari ini". Id diambil dari respons backend;
     * bila tidak ada dan yang mendaftarkan petugas CMS yang sedang login, dicari lewat NIK.
     *
     * @param  array<string, mixed>  $created
     * @param  array<string, mixed>  $data
     */
    private function recordForFrontOffice(array $created, array $data): ?int
    {
        // Hanya id yang jelas milik pasien yang dipakai: id di level atas respons bisa saja id akun.
        $patient = is_array($created['patient'] ?? null) ? $created['patient'] : [];
        $id = $patient['id'] ?? $created['patientId'] ?? null;
        $medicalRecordNumber = $patient['medicalRecordNumber'] ?? $created['medicalRecordNumber'] ?? null;

        // Didaftarkan petugas yang login CMS: pastikan lewat NIK agar tidak tertukar dengan pasien lain.
        if (app(ApiSession::class)->check('cms')) {
            $match = collect(rescue(fn () => $this->api->as('cms')->get('cms/patients', ['search' => $data['nik'], 'limit' => 10])->array(), [], false))
                ->first(fn ($row) => is_array($row) && (string) ($row['nik'] ?? '') === (string) $data['nik']);
            $id = $match['id'] ?? $id;
            $medicalRecordNumber = $match['medicalRecordNumber'] ?? $medicalRecordNumber;
        }

        if ($id === null) {
            return null;
        }

        NewPatientsToday::record([
            'id' => (int) $id,
            'name' => (string) $data['fullName'],
            'medicalRecordNumber' => $medicalRecordNumber,
            'nik' => (string) $data['nik'],
            'company' => $data['companySelection'] === self::OTHER_COMPANY
                ? ($data['companyNameOther'] ?? null)
                : collect(rescue(fn () => $this->api->cachedGet('public/companies')->array(), [], false))->firstWhere('id', (int) $data['companySelection'])['name'] ?? null,
        ]);

        return (int) $id;
    }
}
