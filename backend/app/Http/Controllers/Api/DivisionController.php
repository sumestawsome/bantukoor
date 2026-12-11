<?php

namespace App\Http\Controllers\Api;

use App\Models\Division;
use App\Policies\DivisionPolicy;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class DivisionController extends BaseController
{
    /**
     * Tampilkan seluruh divisi ormawa.
     */
    public function index(Request $request): JsonResponse
    {
        $query = Division::with(['coordinator', 'ormawa', 'designSystem.colors', 'designSystem.links'])
            ->withCount(['members', 'tasks', 'events']);

        if ($request->filled('ormawa_id')) {
            $query->where('ormawa_id', $request->ormawa_id);
        }

        if ($request->has('is_active')) {
            $query->where('is_active', filter_var($request->is_active, FILTER_VALIDATE_BOOLEAN));
        }

        $divisions = $query->get();

        return $this->success($divisions, 'Daftar divisi berhasil diambil');
    }

    /**
     * Tambah divisi baru.
     */
    public function store(Request $request): JsonResponse
    {
        if (! app(DivisionPolicy::class)->create($request->user())) {
            return $this->error('Hanya super admin atau pengurus divisi yang dapat menambah divisi.', 403);
        }

        $validated = $request->validate([
            'ormawa_id' => 'required|exists:ormawas,id',
            'name' => 'required|string|max:255',
            'slug' => 'nullable|string|max:255',
            'description' => 'nullable|string',
            'coordinator_id' => 'nullable|exists:users,id',
            'is_active' => 'nullable|boolean',
            'is_core' => 'nullable|boolean',
        ]);

        $validated['slug'] = $validated['slug'] ?? Str::slug($validated['name']);
        $validated['is_active'] = $validated['is_active'] ?? true;
        $validated['is_core'] = $validated['is_core'] ?? false;

        $division = Division::create($validated);

        return $this->success($division->load(['coordinator', 'ormawa']), 'Divisi berhasil dibuat', 201);
    }

    /**
     * Detail informasi spesifik divisi.
     */
    public function show(string|int $id): JsonResponse
    {
        $division = Division::with([
            'ormawa',
            'coordinator',
            'members',
            'designSystem.colors',
            'designSystem.links',
        ])->find($id);

        if (! $division) {
            return $this->error('Divisi tidak ditemukan', 404);
        }

        return $this->success($division, 'Detail divisi berhasil diambil');
    }

    /**
     * Perbarui data divisi.
     */
    public function update(Request $request, string|int $id): JsonResponse
    {
        $division = Division::find($id);

        if (! $division) {
            return $this->error('Divisi tidak ditemukan', 404);
        }

        if (! app(DivisionPolicy::class)->update($request->user(), $division)) {
            return $this->error('Anda tidak memiliki hak akses untuk mengubah divisi ini.', 403);
        }

        $validated = $request->validate([
            'name' => 'sometimes|required|string|max:255',
            'slug' => 'nullable|string|max:255',
            'description' => 'nullable|string',
            'coordinator_id' => 'nullable|exists:users,id',
            'is_active' => 'nullable|boolean',
            'is_core' => 'nullable|boolean',
        ]);

        if (isset($validated['name']) && empty($validated['slug'])) {
            $validated['slug'] = Str::slug($validated['name']);
        }

        $division->update($validated);

        return $this->success($division->fresh(['coordinator', 'ormawa']), 'Divisi berhasil diperbarui');
    }

    /**
     * Daftar anggota dalam divisi tersebut.
     */
    public function members(string|int $id): JsonResponse
    {
        $division = Division::find($id);

        if (! $division) {
            return $this->error('Divisi tidak ditemukan', 404);
        }

        $members = $division->members()->get();

        return $this->success($members, 'Daftar anggota divisi berhasil diambil');
    }
}

