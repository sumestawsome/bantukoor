<?php

namespace App\Http\Controllers\Api;

use App\Models\Task;
use App\Models\TaskUpload;
use App\Models\User;
use App\Policies\TaskPolicy;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class TaskUploadController extends BaseController
{
    /**
     * Simpan riwayat file upload atau link kerja (Canva, Figma, Drive) hasil kerja PIC.
     */
    public function store(Request $request, string|int $taskId): JsonResponse
    {
        $task = Task::find($taskId);

        if (! $task) {
            return $this->error('Tugas tidak ditemukan', 404);
        }

        $actor = $request->user();
        if (! $actor) {
            return $this->error('Autentikasi diperlukan untuk mengunggah hasil pengerjaan.', 401);
        }

        if (! app(TaskPolicy::class)->executeTask($actor, $task)) {
            return $this->error('Anda tidak memiliki hak akses untuk mengunggah hasil pada tugas ini.', 403);
        }

        $validated = $request->validate([
            'file' => 'nullable|file|max:25600', // max 25MB
            'file_url' => 'nullable|string|max:500',
            'thumbnail_url' => 'nullable|string|max:500',
            'cloud_public_id' => 'nullable|string|max:100',
            'file_name' => 'nullable|string|max:255',
            'file_size' => 'nullable|integer',
            'file_type' => 'nullable|string|max:100',
            'source_link' => 'nullable|string|max:500',
            'source_link_type' => 'nullable|in:canva,figma,google_docs,google_sheets,google_drive,other',
            'output_type' => 'nullable|in:image,pdf,spreadsheet,document,link,other',
            'notes' => 'nullable|string',
            'is_final_candidate' => 'nullable|boolean',
        ]);

        $fileUrl = $validated['file_url'] ?? null;
        $fileName = $validated['file_name'] ?? null;
        $fileSize = $validated['file_size'] ?? null;
        $fileType = $validated['file_type'] ?? null;
        $outputType = $validated['output_type'] ?? 'link';
        $sourceLink = $validated['source_link'] ?? null;
        $sourceLinkType = $validated['source_link_type'] ?? null;

        // Jika ada unggahan berkas biner langsung
        if ($request->hasFile('file')) {
            $uploadedFile = $request->file('file');
            $storedPath = $uploadedFile->store('task_uploads', 'public');
            $fileUrl = asset('storage/'.$storedPath);
            $fileName = $fileName ?: $uploadedFile->getClientOriginalName();
            $fileSize = $uploadedFile->getSize();
            $fileType = $uploadedFile->getClientMimeType();

            // Deteksi otomatis output_type jika belum dispesifikasikan
            if (empty($validated['output_type'])) {
                if (str_starts_with($fileType, 'image/')) {
                    $outputType = 'image';
                } elseif ($fileType === 'application/pdf') {
                    $outputType = 'pdf';
                } elseif (str_contains($fileType, 'sheet') || str_contains($fileType, 'csv')) {
                    $outputType = 'spreadsheet';
                } elseif (str_contains($fileType, 'word') || str_contains($fileType, 'document')) {
                    $outputType = 'document';
                } else {
                    $outputType = 'other';
                }
            }
        }

        // Deteksi source_link_type otomatis jika ada tautan
        if ($sourceLink && empty($sourceLinkType)) {
            $lowerLink = strtolower($sourceLink);
            if (str_contains($lowerLink, 'canva.com')) {
                $sourceLinkType = 'canva';
            } elseif (str_contains($lowerLink, 'figma.com')) {
                $sourceLinkType = 'figma';
            } elseif (str_contains($lowerLink, 'docs.google.com/document')) {
                $sourceLinkType = 'google_docs';
            } elseif (str_contains($lowerLink, 'docs.google.com/spreadsheets')) {
                $sourceLinkType = 'google_sheets';
            } elseif (str_contains($lowerLink, 'drive.google.com')) {
                $sourceLinkType = 'google_drive';
            } else {
                $sourceLinkType = 'other';
            }
        }

        $nextVersion = (TaskUpload::where('task_id', $taskId)->max('version_number') ?? 0) + 1;
        $user = $actor;

        // Tandai upload sebelumnya sebagai bukan final jika upload baru diset final
        $isFinal = $validated['is_final_candidate'] ?? true;
        if ($isFinal) {
            TaskUpload::where('task_id', $taskId)->update(['is_final_candidate' => false]);
        }

        $upload = TaskUpload::create([
            'task_id' => $taskId,
            'version_number' => $nextVersion,
            'file_url' => $fileUrl,
            'thumbnail_url' => $validated['thumbnail_url'] ?? null,
            'cloud_public_id' => $validated['cloud_public_id'] ?? null,
            'file_name' => $fileName,
            'file_size' => $fileSize,
            'file_type' => $fileType,
            'source_link' => $sourceLink,
            'source_link_type' => $sourceLinkType,
            'output_type' => $outputType,
            'notes' => $validated['notes'] ?? null,
            'is_final_candidate' => $isFinal,
            'uploaded_by' => $user ? $user->id : $task->pic_id,
        ]);

        // Perbarui tautan utama di task jika tersedia
        $taskUpdates = [];
        if (! empty($fileUrl)) {
            $taskUpdates['result_design_url'] = $fileUrl;
        }
        if (! empty($sourceLink)) {
            $taskUpdates['source_link'] = $sourceLink;
        }
        if (! empty($taskUpdates)) {
            $task->update($taskUpdates);
        }

        return $this->success(
            $upload->load('uploadedBy'),
            "Versi {$nextVersion} hasil pengerjaan berhasil diunggah",
            201
        );
    }

    /**
     * Edit/perbarui catatan, file, atau tautan pada riwayat unggahan.
     */
    public function update(Request $request, string|int $taskIdOrUploadId, string|int $uploadId = null): JsonResponse
    {
        $id = $uploadId ?? $taskIdOrUploadId;
        $upload = TaskUpload::find($id);

        if (! $upload) {
            return $this->error('Berkas upload tidak ditemukan', 404);
        }

        $actor = $request->user();
        if (! $actor) {
            return $this->error('Autentikasi diperlukan untuk mengubah riwayat berkas.', 401);
        }

        $task = $upload->task;
        if (! $task || ! app(TaskPolicy::class)->executeTask($actor, $task)) {
            return $this->error('Anda tidak memiliki hak akses untuk mengubah riwayat berkas ini.', 403);
        }

        $validated = $request->validate([
            'file_name' => 'nullable|string|max:255',
            'file_url' => 'nullable|string|max:500',
            'source_link' => 'nullable|string|max:500',
            'source_link_type' => 'nullable|in:canva,figma,google_docs,google_sheets,google_drive,other',
            'output_type' => 'nullable|in:image,pdf,spreadsheet,document,link,other',
            'notes' => 'nullable|string',
            'is_final_candidate' => 'nullable|boolean',
        ]);

        $updates = [];
        foreach (['file_name', 'file_url', 'source_link', 'source_link_type', 'output_type', 'notes'] as $field) {
            if (array_key_exists($field, $validated)) {
                $updates[$field] = $validated[$field];
            }
        }

        if (array_key_exists('is_final_candidate', $validated)) {
            $updates['is_final_candidate'] = (bool) $validated['is_final_candidate'];
            if ($updates['is_final_candidate']) {
                TaskUpload::where('task_id', $upload->task_id)
                    ->where('id', '!=', $upload->id)
                    ->update(['is_final_candidate' => false]);
            }
        }

        $upload->update($updates);

        return $this->success(
            $upload->fresh('uploadedBy'),
            'Riwayat hasil pengerjaan berhasil diperbarui'
        );
    }

    /**
     * Hapus riwayat berkas pengerjaan.
     */
    public function destroy(Request $request, string|int $taskIdOrUploadId, string|int $uploadId = null): JsonResponse
    {
        $id = $uploadId ?? $taskIdOrUploadId;
        $upload = TaskUpload::find($id);

        if (! $upload) {
            return $this->error('Berkas upload tidak ditemukan', 404);
        }

        $actor = $request->user();
        if (! $actor) {
            return $this->error('Autentikasi diperlukan untuk menghapus riwayat berkas.', 401);
        }

        $task = $upload->task;
        if (! $task || ! app(TaskPolicy::class)->executeTask($actor, $task)) {
            return $this->error('Anda tidak memiliki hak akses untuk menghapus riwayat berkas ini.', 403);
        }

        // Hapus file fisik jika tersimpan di local storage
        if (! empty($upload->file_url) && str_contains($upload->file_url, '/storage/task_uploads/')) {
            $relativePath = 'task_uploads/'.basename($upload->file_url);
            Storage::disk('public')->delete($relativePath);
        }

        $upload->delete();

        return $this->success(null, 'Riwayat berkas berhasil dihapus');
    }
}
