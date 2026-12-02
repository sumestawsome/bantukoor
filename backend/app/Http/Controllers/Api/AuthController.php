<?php

namespace App\Http\Controllers\Api;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthController extends BaseController
{
    /**
     * Register user baru.
     */
    public function register(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|string|email|max:255|unique:users,email',
            'password' => 'required|string|min:6',
            'whatsapp_number' => 'required|string|max:30',
            'ormawa_id' => 'nullable|exists:ormawas,id',
            'division_id' => 'nullable|exists:divisions,id',
            'global_role' => 'nullable|in:super_admin,koordinator_divisi,sekretaris_divisi,koordinator_acara,anggota',
        ]);

        $user = User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => Hash::make($validated['password']),
            'whatsapp_number' => $validated['whatsapp_number'],
            'ormawa_id' => $validated['ormawa_id'] ?? null,
            'division_id' => $validated['division_id'] ?? null,
            'global_role' => $validated['global_role'] ?? 'anggota',
            'is_active' => true,
        ]);

        $token = $user->createToken('auth_token')->plainTextToken;

        return $this->success([
            'token' => $token,
            'user' => $user->load([
                'ormawa',
                'division',
                'divisionMembers.division',
                'eventMembers.event',
            ]),
        ], 'Pendaftaran akun berhasil', 201);
    }

    /**
     * Autentikasi email dan password -> Sanctum PlainTextToken.
     */
    public function login(Request $request): JsonResponse
    {
        $request->validate([
            'email' => 'required|email',
            'password' => 'required|string',
        ]);

        $user = User::where('email', $request->email)->first();

        if (! $user || ! Hash::check($request->password, $user->password)) {
            return $this->error('Kredensial tidak cocok dengan data kami.', 401);
        }

        if (! $user->is_active) {
            return $this->error('Akun Anda berstatus Nonaktif. Hubungi Super Admin atau Koordinator untuk aktivasi.', 403);
        }

        $token = $user->createToken('auth_token')->plainTextToken;

        return $this->success([
            'token' => $token,
            'user' => $user->load([
                'ormawa',
                'division',
                'divisionMembers.division',
                'eventMembers.event',
                'divisions',
                'events',
            ]),
        ], 'Login berhasil');
    }

    /**
     * Cek data sesi pengguna saat ini via Bearer Token.
     */
    public function me(Request $request): JsonResponse
    {
        $user = $request->user()->load([
            'ormawa',
            'division',
            'divisionMembers.division',
            'eventMembers.event',
            'divisions',
            'events',
        ]);

        return $this->success($user, 'Profil pengguna berhasil diambil');
    }

    /**
     * Logout pengguna (hapus token saat ini).
     */
    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return $this->success(null, 'Berhasil logout dan token sesi telah dihapus');
    }
}

