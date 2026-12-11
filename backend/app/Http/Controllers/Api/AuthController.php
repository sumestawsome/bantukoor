<?php

namespace App\Http\Controllers\Api;

use App\Models\User;
use App\Services\WhatsappMessageTemplates;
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
     * Perbarui profil mandiri pengguna yang sedang login (nama & nomor WhatsApp aktif).
     */
    public function updateProfile(Request $request): JsonResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'whatsapp_number' => 'required|string|max:30',
        ]);

        $normalizedWa = WhatsappMessageTemplates::normalizePhoneNumber($validated['whatsapp_number']);
        if (! $normalizedWa) {
            return $this->error('Format nomor WhatsApp tidak valid. Gunakan format 08xxx atau 628xxx (minimal 10 digit).', 422, [
                'whatsapp_number' => ['Format nomor WhatsApp tidak valid.'],
            ]);
        }

        $duplicateExists = User::where('whatsapp_number', $normalizedWa)
            ->where('id', '!=', $user->id)
            ->exists();

        if ($duplicateExists) {
            return $this->error('Nomor WhatsApp tersebut sudah terdaftar pada akun lain.', 422, [
                'whatsapp_number' => ['Nomor WhatsApp sudah digunakan oleh akun lain.'],
            ]);
        }

        $user->update([
            'name' => trim($validated['name']),
            'whatsapp_number' => $normalizedWa,
        ]);

        return $this->success(
            $user->fresh([
                'ormawa',
                'division',
                'divisionMembers.division',
                'eventMembers.event',
                'divisions',
                'events',
            ]),
            'Profil akun dan nomor WhatsApp berhasil diperbarui'
        );
    }

    /**
     * Ubah password pengguna yang sedang login secara mandiri.
     */
    public function updatePassword(Request $request): JsonResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'current_password' => 'required|string',
            'password' => 'required|string|min:6|confirmed',
        ]);

        if (! Hash::check($validated['current_password'], $user->password)) {
            return $this->error('Password saat ini tidak sesuai.', 422, [
                'current_password' => ['Password saat ini tidak sesuai.'],
            ]);
        }

        $user->update([
            'password' => Hash::make($validated['password']),
        ]);

        return $this->success(null, 'Password akun berhasil diperbarui');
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

