<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\Meidac\LoginResult;
use App\Services\Meidac\MeidacApi;
use App\Services\Meidac\MeidacApiException;
use App\Support\ApiSession;
use App\Support\SafeRedirect;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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
     * POST /api/v1/auth/patient/login
     */
    public function store(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $response = $this->api->post('auth/patient/login', $credentials);
        $login = LoginResult::fromResponse($response, ['patient', 'account', 'user']);

        $this->session->login('patient', $login->token, [...$login->user, ...$this->sessionProfile($login->token)]);
        Inertia::flash('success', $response->message ?: 'Login berhasil.');

        return SafeRedirect::intended(SafeRedirect::PATIENT, route('visit.create'));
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
