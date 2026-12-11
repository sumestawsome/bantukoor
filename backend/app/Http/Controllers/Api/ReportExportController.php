<?php

namespace App\Http\Controllers\Api;

use App\Models\Event;
use App\Models\EventMember;
use App\Models\User;
use App\Policies\EventPolicy;
use App\Services\ReportExportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportExportController extends BaseController
{
    public function __construct(
        protected ReportExportService $exportService
    ) {}

    /**
     * Unduh rekap job desk, progres kepanitiaan, dan skor risiko dalam format CSV atau XLSX asli.
     */
    public function export(Request $request): StreamedResponse|BinaryFileResponse|JsonResponse
    {
        $user = $request->user();
        $validated = $request->validate([
            'format' => 'nullable|in:csv,xlsx',
            'scope' => 'nullable|in:all,by_division,by_pic,by_status,deadline,risk,event_progress',
            'event_id' => 'nullable|integer|exists:events,id',
            'division_id' => 'nullable|integer|exists:divisions,id',
            'pic_id' => 'nullable|integer|exists:users,id',
            'status' => 'nullable|string|max:50',
            'priority' => 'nullable|in:rendah,sedang,tinggi,kritis',
            'type' => 'nullable|in:acara,divisi',
            'deadline_filter' => 'nullable|string|max:50',
            'include_archived' => 'nullable|boolean',
            'search' => 'nullable|string|max:150',
        ]);

        if (! $this->authorizeExport($user, $validated)) {
            return $this->error('Anda tidak memiliki hak akses untuk mengekspor rekap laporan pada lingkup ini.', 403);
        }

        $format = $validated['format'] ?? 'csv';
        $scope = $validated['scope'] ?? 'all';
        $filters = $validated;
        $filters['scope'] = $scope;

        // Koordinator divisi tanpa filter division_id tetap terikat pada divisi mereka (kecuali super_admin / sekretaris_divisi pusat)
        if ($user->global_role === 'koordinator_divisi' && empty($filters['division_id']) && $user->division_id) {
            // Memperbolehkan divisi mereka sendiri saat export scope divisi
            if ($scope === 'by_division') {
                $filters['division_id'] = $user->division_id;
            }
        }

        $dataset = $this->exportService->buildDataset($user, $filters);
        $filename = $this->exportService->buildFilename($scope, $format);

        if ($format === 'xlsx') {
            $xlsxPath = $this->exportService->generateXlsxFilePath($dataset);

            return response()->download(
                $xlsxPath,
                $filename,
                [
                    'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                    'Cache-Control' => 'no-store, no-cache',
                ]
            )->deleteFileAfterSend(true);
        }

        return $this->exportService->streamCsvDownload($dataset, $filename);
    }

    private function authorizeExport(?User $user, array $validated): bool
    {
        if (! $user) {
            return false;
        }

        if ($user->global_role === 'super_admin') {
            return true;
        }

        if (in_array($user->global_role, ['koordinator_divisi', 'sekretaris_divisi'], true)) {
            if (! empty($validated['division_id']) && $user->division_id && (int) $validated['division_id'] !== (int) $user->division_id) {
                return false;
            }

            return true;
        }

        if ($user->global_role === 'koordinator_acara') {
            if (! empty($validated['event_id'])) {
                $event = Event::find($validated['event_id']);

                return $event !== null && app(EventPolicy::class)->update($user, $event);
            }

            return true;
        }

        // Anggota hanya diizinkan ekspor apabila menjabat sebagai ketua/sekretaris/koor_sie di event target
        if (! empty($validated['event_id'])) {
            $em = EventMember::where('event_id', (int) $validated['event_id'])
                ->where('user_id', $user->id)
                ->first();

            return $em !== null && in_array($em->role_in_event, ['ketua_panitia', 'wakil_ketua', 'sekretaris', 'koor_sie'], true);
        }

        return false;
    }
}
