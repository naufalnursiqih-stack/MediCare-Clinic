<?php

namespace App\Http\Controllers\Cms;

use App\Enums\StaffRole;
use App\Http\Controllers\Controller;
use App\Services\Meidac\LoginResult;
use App\Services\Meidac\MeidacApi;
use App\Services\Meidac\MeidacApiException;
use App\Support\ApiSession;
use App\Support\SafeRedirect;
use App\Support\StaffAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AuthController extends Controller
{
    public function __construct(
        private readonly MeidacApi $api,
        private readonly ApiSession $session,
    ) {}

    public function create(): Response|RedirectResponse
    {
        if ($this->session->check('cms')) {
            return to_route('cms.dashboard');
        }

        return Inertia::render('cms/auth/login');
    }

    /**
     * POST /api/v1/auth/cms/login
     */
    public function store(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $response = $this->api->post('auth/cms/login', $credentials);
        $login = LoginResult::fromResponse($response, ['user', 'cmsUser', 'account']);

        $this->session->login('cms', $login->token, $login->user);
        $this->session->updateUser('cms', $this->withUnitCode($login->user));
        Inertia::flash('success', $response->message ?: 'Login berhasil.');

        $role = (new StaffAccess($this->session))->role() ?? StaffRole::SuperUser;

        return SafeRedirect::intended(SafeRedirect::CMS, route($role->homeRoute()), $role);
    }

    /**
     * Unit akun (unitCode) menentukan dasbor NURSE & DOCTOR unit penunjang. Bila respons login
     * tidak memuatnya, dilengkapi dari GET auth/cms/me.
     *
     * @param  array<string, mixed>  $user
     * @return array<string, mixed>
     */
    private function withUnitCode(array $user): array
    {
        $role = is_array($user['role'] ?? null) ? ($user['role']['code'] ?? $user['role']['name'] ?? null) : ($user['role'] ?? null);

        if (array_key_exists('unitCode', $user) || ! in_array(strtoupper((string) $role), ['NURSE', 'DOCTOR'], true)) {
            return $user;
        }

        $account = rescue(fn () => $this->api->as('cms')->get('auth/cms/me')->array(), [], false);

        return array_key_exists('unitCode', $account) ? [...$user, 'unitCode' => $account['unitCode'], 'unitName' => $account['unitName'] ?? null] : $user;
    }

    /**
     * POST /api/v1/auth/cms/logout
     */
    public function destroy(): RedirectResponse
    {
        try {
            $this->api->as('cms')->post('auth/cms/logout');
        } catch (MeidacApiException) {
            // Token mungkin sudah kedaluwarsa; sesi lokal tetap dihapus.
        }

        $this->session->logout('cms');
        Inertia::flash('success', 'Anda telah keluar dari CMS.');

        return to_route('cms.login');
    }
}
