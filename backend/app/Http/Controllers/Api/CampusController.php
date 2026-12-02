<?php

namespace App\Http\Controllers\Api;

use App\Models\Campus;
use Illuminate\Http\JsonResponse;

class CampusController extends BaseController
{
    /**
     * Tampilkan seluruh daftar kampus.
     */
    public function index(): JsonResponse
    {
        $campuses = Campus::withCount('ormawas')->get();

        return $this->success($campuses, 'Daftar kampus berhasil diambil');
    }

    /**
     * Tampilkan detail kampus beserta ormawa di dalamnya.
     */
    public function show(string|int $id): JsonResponse
    {
        $campus = Campus::with('ormawas')->find($id);

        if (! $campus) {
            return $this->error('Kampus tidak ditemukan', 404);
        }

        return $this->success($campus, 'Detail kampus berhasil diambil');
    }
}

