<?php

namespace App\Http\Controllers\Api;

use App\Models\DesignSystem;
use App\Models\DesignSystemColor;
use App\Models\DesignSystemLink;
use App\Models\Division;
use App\Models\Event;
use App\Policies\DivisionPolicy;
use App\Policies\EventPolicy;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DesignSystemController extends BaseController
{
    /**
     * Simpan atau update Design System untuk Acara atau Divisi (Polymorphic).
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'designable_type' => 'required|string',
            'designable_id' => 'required|integer',
            'visual_direction' => 'nullable|string',
            'supergraphic_notes' => 'nullable|string',
            'notes_for_team' => 'nullable|string',
            'colors' => 'nullable|array',
            'colors.*.hex_code' => 'required_with:colors|string|max:10',
            'colors.*.color_name' => 'nullable|string|max:50',
            'colors.*.order_index' => 'nullable|integer',
            'links' => 'nullable|array',
            'links.*.category' => 'required_with:links|in:redaction,design_reference,drive_asset,archive_drive',
            'links.*.label' => 'nullable|string|max:150',
            'links.*.url' => 'required_with:links|string',
            'links.*.service_type' => 'required_with:links|in:google_docs,google_drive,canva,figma,pinterest,youtube,other',
        ]);

        // Normalize polymorphic type
        $typeMap = [
            'event' => Event::class,
            'events' => Event::class,
            'division' => Division::class,
            'divisions' => Division::class,
        ];

        $lowerType = strtolower($validated['designable_type']);
        $morphClass = $typeMap[$lowerType] ?? $validated['designable_type'];

        // Validate target entity existence
        if (! class_exists($morphClass) || ! in_array($morphClass, [Event::class, Division::class])) {
            return $this->error('Target designable_type harus berupa event atau division.', 422);
        }

        $targetModel = $morphClass::find($validated['designable_id']);
        if (! $targetModel) {
            return $this->error("Data target {$validated['designable_type']} dengan ID {$validated['designable_id']} tidak ditemukan.", 404);
        }

        $actor = $request->user();
        $authorized = $targetModel instanceof Event
            ? app(EventPolicy::class)->update($actor, $targetModel)
            : app(DivisionPolicy::class)->update($actor, $targetModel);

        if (! $authorized) {
            return $this->error('Anda tidak memiliki hak akses untuk mengubah Design System ini.', 403);
        }

        $designSystem = DB::transaction(function () use ($morphClass, $validated) {
            $ds = DesignSystem::updateOrCreate(
                [
                    'designable_type' => $morphClass,
                    'designable_id' => $validated['designable_id'],
                ],
                [
                    'visual_direction' => $validated['visual_direction'] ?? null,
                    'supergraphic_notes' => $validated['supergraphic_notes'] ?? null,
                    'notes_for_team' => $validated['notes_for_team'] ?? null,
                ]
            );

            // Sync colors if provided
            if (isset($validated['colors'])) {
                $ds->colors()->delete();
                foreach ($validated['colors'] as $index => $colorData) {
                    DesignSystemColor::create([
                        'design_system_id' => $ds->id,
                        'hex_code' => $colorData['hex_code'],
                        'color_name' => $colorData['color_name'] ?? null,
                        'order_index' => $colorData['order_index'] ?? ($index + 1),
                    ]);
                }
            }

            // Sync links if provided
            if (isset($validated['links'])) {
                $ds->links()->delete();
                foreach ($validated['links'] as $linkData) {
                    DesignSystemLink::create([
                        'design_system_id' => $ds->id,
                        'category' => $linkData['category'],
                        'label' => $linkData['label'] ?? null,
                        'url' => $linkData['url'],
                        'service_type' => $linkData['service_type'],
                    ]);
                }
            }

            return $ds->fresh(['colors', 'links', 'designable']);
        });

        return $this->success($designSystem, 'Design System berhasil disimpan');
    }
}

