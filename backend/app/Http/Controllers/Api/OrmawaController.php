<?php

namespace App\Http\Controllers\Api;

use App\Models\Ormawa;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OrmawaController extends BaseController
{
    /**
     * Tampilkan daftar organisasi mahasiswa.
     */
    public function index(Request $request): JsonResponse
    {
        $query = Ormawa::with('campus')->withCount(['divisions', 'events', 'users']);

        if ($request->filled('campus_id')) {
            $query->where('campus_id', $request->campus_id);
        }

        if ($request->filled('type')) {
            $query->where('type', $request->type);
        }

        $ormawas = $query->get();

        return $this->success($ormawas, 'Daftar ormawa berhasil diambil');
    }

    /**
     * Tampilkan detail spesifik ormawa beserta divisi dan acara aktif.
     */
    public function show(string|int $id): JsonResponse
    {
        $ormawa = Ormawa::with(['campus', 'divisions.coordinator', 'events'])->find($id);

        if (! $ormawa) {
            return $this->error('Ormawa tidak ditemukan', 404);
        }

        return $this->success($ormawa, 'Detail ormawa berhasil diambil');
    }

    /**
     * Update profil / konfigurasi ormawa.
     */
    public function update(Request $request, string|int $id): JsonResponse
    {
        $actor = $request->user();
        if (! $actor || ! in_array($actor->global_role, ['super_admin', 'koordinator_divisi'], true)) {
            return $this->error('Hanya super admin atau koordinator divisi yang dapat mengubah data ormawa.', 403);
        }

        $ormawa = Ormawa::find($id);

        if (! $ormawa) {
            return $this->error('Ormawa tidak ditemukan', 404);
        }

        $validated = $request->validate([
            'name' => 'sometimes|required|string|max:255',
            'short_name' => 'sometimes|required|string|max:100',
            'type' => 'sometimes|required|in:BEM,DPM,HMJ,UKM,KOMUNITAS,LAINNYA',
            'whatsapp_group_id' => 'nullable|string|max:100',
            'logo_url' => 'nullable|url|max:255',
        ]);

        $ormawa->update($validated);

        return $this->success($ormawa->fresh(['campus']), 'Data ormawa berhasil diperbarui');
    }
}

