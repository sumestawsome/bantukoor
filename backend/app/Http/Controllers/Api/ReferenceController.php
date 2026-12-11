<?php

namespace App\Http\Controllers\Api;

use App\Models\DesignReference;
use App\Policies\DesignReferencePolicy;
use App\Services\ReferenceMatcherService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class ReferenceController extends BaseController
{
    public function __construct(
        protected ReferenceMatcherService $matcherService
    ) {}

    /**
     * Rekomendasi referensi arsip cerdas (0 AI API Quota) berdasarkan teks/judul job desk.
     */
    public function recommend(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'query' => 'required|string|min:2',
            'limit' => 'nullable|integer|min:1|max:20',
            'category' => 'nullable|string|max:100',
            'design_type' => 'nullable|string|max:100',
            'description' => 'nullable|string|max:1000',
        ]);

        $query = trim($validated['query']);
        $limit = (int) ($validated['limit'] ?? 5);
        $category = $validated['category'] ?? null;
        $designType = $validated['design_type'] ?? null;
        $description = $validated['description'] ?? null;

        $recommendations = $this->matcherService->recommend($query, $limit, $category, $designType, $description);

        return $this->success($recommendations, count($recommendations).' rekomendasi referensi ditemukan.');
    }

    /**
     * Daftar Bank Referensi Desain dengan pencarian & filter.
     */
    public function index(Request $request): JsonResponse
    {
        $query = DesignReference::query()->select([
            'id',
            'ormawa_id',
            'division_id',
            'title',
            'year',
            'event_name',
            'division_name',
            'design_type',
            'category',
            'subcategory',
            'drive_url',
            'thumbnail_url',
            'color_palette',
            'source',
            'pic_name',
            'created_at',
            DB::raw('COALESCE(JSON_LENGTH(files), 0) as files_count'),
        ]);

        if ($request->filled('search')) {
            $search = trim((string) $request->query('search'));
            $query->where(function ($q) use ($search) {
                $q->where('title', 'like', "%{$search}%")
                    ->orWhere('event_name', 'like', "%{$search}%")
                    ->orWhere('category', 'like', "%{$search}%")
                    ->orWhere('subcategory', 'like', "%{$search}%")
                    ->orWhere('style_notes', 'like', "%{$search}%")
                    ->orWhereJsonContains('keywords', strtolower($search));
            });
        }

        if ($request->filled('design_type')) {
            $query->where('design_type', $request->query('design_type'));
        }

        if ($request->filled('year')) {
            $query->where('year', (int) $request->query('year'));
        }

        if ($request->filled('category')) {
            $query->where('category', $request->query('category'));
        }

        if ($request->filled('source')) {
            $query->where('source', $request->query('source'));
        }

        $perPage = (int) $request->query('per_page', 24);
        $references = $query->orderByDesc('year')
            ->orderBy('title')
            ->paginate($perPage);

        // Cache daftar filter unik 5 menit agar pagination/filtering tidak mengulang 2 DISTINCT scan
        $filters = Cache::remember('bantukoor:references_filters', 300, function () {
            return [
                'design_types' => DesignReference::whereNotNull('design_type')
                    ->distinct()
                    ->pluck('design_type')
                    ->filter()
                    ->values()
                    ->all(),
                'years' => DesignReference::whereNotNull('year')
                    ->distinct()
                    ->orderByDesc('year')
                    ->pluck('year')
                    ->filter()
                    ->values()
                    ->all(),
            ];
        });

        return response()->json([
            'success' => true,
            'message' => 'Daftar referensi berhasil dimuat',
            'data' => $references->items(),
            'pagination' => [
                'current_page' => $references->currentPage(),
                'last_page' => $references->lastPage(),
                'per_page' => $references->perPage(),
                'total' => $references->total(),
            ],
            'filters' => $filters,
        ]);
    }

    /**
     * Tambah referensi baru ke Bank Referensi.
     */
    public function store(Request $request): JsonResponse
    {
        if (! app(DesignReferencePolicy::class)->manage($request->user())) {
            return $this->error('Hanya admin atau koordinator yang dapat menambahkan referensi desain.', 403);
        }

        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'year' => 'nullable|integer|min:2000|max:2099',
            'event_name' => 'nullable|string|max:255',
            'division_name' => 'nullable|string|max:255',
            'design_type' => 'nullable|string|max:100',
            'category' => 'nullable|string|max:100',
            'subcategory' => 'nullable|string|max:100',
            'drive_url' => 'nullable|url|max:1000',
            'thumbnail_url' => 'nullable|url|max:1000',
            'keywords' => 'nullable',
            'color_palette' => 'nullable',
            'style_notes' => 'nullable|string',
            'source' => 'nullable|string|max:100',
            'files' => 'nullable|array',
        ]);

        $user = $request->user();

        // Normalisasi keywords
        $keywords = [];
        if (! empty($validated['keywords'])) {
            if (is_array($validated['keywords'])) {
                $keywords = array_values(array_filter(array_map('trim', $validated['keywords'])));
            } else {
                $keywords = array_values(array_filter(array_map('trim', explode(',', (string) $validated['keywords']))));
            }
        }

        // Normalisasi color_palette
        $palette = [];
        if (! empty($validated['color_palette'])) {
            if (is_array($validated['color_palette'])) {
                $palette = array_values(array_filter(array_map('trim', $validated['color_palette'])));
            } else {
                $palette = array_values(array_filter(array_map('trim', preg_split('/[\r\n,]+/', (string) $validated['color_palette']))));
            }
        }

        $reference = DesignReference::create([
            'ormawa_id' => $user?->ormawa_id,
            'division_id' => $user?->division_id,
            'title' => trim($validated['title']),
            'year' => $validated['year'] ?? date('Y'),
            'event_name' => $validated['event_name'] ?? null,
            'division_name' => $validated['division_name'] ?? null,
            'design_type' => $validated['design_type'] ?? 'lainnya',
            'category' => $validated['category'] ?? 'Desain Grafis & Publikasi',
            'subcategory' => $validated['subcategory'] ?? null,
            'drive_url' => $validated['drive_url'] ?? null,
            'thumbnail_url' => $validated['thumbnail_url'] ?? null,
            'keywords' => $keywords,
            'color_palette' => $palette,
            'style_notes' => $validated['style_notes'] ?? null,
            'source' => $validated['source'] ?? 'Manual',
            'pic_name' => $user?->name,
            'files' => $validated['files'] ?? [],
        ]);

        Cache::forget('bantukoor:references_filters');

        return $this->success($reference, 'Referensi desain berhasil ditambahkan ke Bank Referensi', 201);
    }

    /**
     * Detail satu referensi desain.
     */
    public function show(int $id): JsonResponse
    {
        $reference = DesignReference::find($id);

        if (! $reference) {
            return $this->error('Referensi desain tidak ditemukan', 404);
        }

        return $this->success($reference, 'Detail referensi berhasil dimuat');
    }

    /**
     * Perbarui data referensi desain.
     */
    public function update(Request $request, int $id): JsonResponse
    {
        $reference = DesignReference::find($id);

        if (! $reference) {
            return $this->error('Referensi desain tidak ditemukan', 404);
        }

        if (! app(DesignReferencePolicy::class)->manage($request->user(), $reference)) {
            return $this->error('Hanya admin atau koordinator yang dapat mengubah referensi desain.', 403);
        }

        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'year' => 'nullable|integer|min:2000|max:2099',
            'event_name' => 'nullable|string|max:255',
            'division_name' => 'nullable|string|max:255',
            'design_type' => 'nullable|string|max:100',
            'category' => 'nullable|string|max:100',
            'subcategory' => 'nullable|string|max:100',
            'drive_url' => 'nullable|url|max:1000',
            'thumbnail_url' => 'nullable|url|max:1000',
            'keywords' => 'nullable',
            'color_palette' => 'nullable',
            'style_notes' => 'nullable|string',
            'files' => 'nullable|array',
        ]);

        // Normalisasi keywords
        if (array_key_exists('keywords', $validated)) {
            if (is_array($validated['keywords'])) {
                $validated['keywords'] = array_values(array_filter(array_map('trim', $validated['keywords'])));
            } else {
                $validated['keywords'] = array_values(array_filter(array_map('trim', explode(',', (string) $validated['keywords']))));
            }
        }

        // Normalisasi color_palette
        if (array_key_exists('color_palette', $validated)) {
            if (is_array($validated['color_palette'])) {
                $validated['color_palette'] = array_values(array_filter(array_map('trim', $validated['color_palette'])));
            } else {
                $validated['color_palette'] = array_values(array_filter(array_map('trim', preg_split('/[\r\n,]+/', (string) $validated['color_palette']))));
            }
        }

        $reference->update($validated);
        Cache::forget('bantukoor:references_filters');

        return $this->success($reference, 'Referensi desain berhasil diperbarui');
    }

    /**
     * Hapus referensi desain.
     */
    public function destroy(Request $request, int $id): JsonResponse
    {
        $reference = DesignReference::find($id);

        if (! $reference) {
            return $this->error('Referensi desain tidak ditemukan', 404);
        }

        if (! app(DesignReferencePolicy::class)->manage($request->user(), $reference)) {
            return $this->error('Hanya admin atau koordinator yang dapat menghapus referensi desain.', 403);
        }

        $reference->delete();
        Cache::forget('bantukoor:references_filters');

        return $this->success(null, 'Referensi desain berhasil dihapus');
    }
}

