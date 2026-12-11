<?php

namespace App\Http\Controllers\Api;

use App\Models\Task;
use App\Models\TaskChecklist;
use App\Policies\TaskPolicy;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TaskChecklistController extends BaseController
{
    /**
     * Tambahkan butir checklist baru untuk sebuah tugas.
     */
    public function store(Request $request, string|int $taskId): JsonResponse
    {
        $task = Task::find($taskId);

        if (! $task) {
            return $this->error('Tugas tidak ditemukan', 404);
        }

        if (! app(TaskPolicy::class)->executeTask($request->user(), $task)) {
            return $this->error('Anda tidak memiliki hak akses untuk mengubah checklist tugas ini.', 403);
        }

        $validated = $request->validate([
            'label' => 'nullable|string|max:255',
            'title' => 'nullable|string|max:255',
            'order_index' => 'nullable|integer',
        ]);

        $label = $validated['label'] ?? $validated['title'] ?? null;
        if (! $label) {
            return $this->error('Judul item checklist wajib diisi', 422);
        }

        $maxOrder = TaskChecklist::where('task_id', $taskId)->max('order_index') ?? 0;

        $checklist = TaskChecklist::create([
            'task_id' => $taskId,
            'label' => $label,
            'is_done' => false,
            'order_index' => $validated['order_index'] ?? ($maxOrder + 1),
        ]);

        return $this->success($checklist, 'Item checklist berhasil ditambahkan', 201);
    }

    /**
     * Update butir checklist (toggle centang is_done / edit label).
     */
    public function update(Request $request, string|int $id): JsonResponse
    {
        $checklist = TaskChecklist::find($id);

        if (! $checklist) {
            return $this->error('Item checklist tidak ditemukan', 404);
        }

        $task = $checklist->task;
        if (! $task || ! app(TaskPolicy::class)->executeTask($request->user(), $task)) {
            return $this->error('Anda tidak memiliki hak akses untuk memperbarui checklist tugas ini.', 403);
        }

        $validated = $request->validate([
            'label' => 'nullable|string|max:255',
            'is_done' => 'nullable|boolean',
            'order_index' => 'nullable|integer',
        ]);

        $user = $request->user();

        // If is_done provided explicitly, use it; otherwise toggle current state
        if ($request->has('is_done')) {
            $isDone = filter_var($request->is_done, FILTER_VALIDATE_BOOLEAN);
        } else {
            $isDone = ! $checklist->is_done;
        }

        $checklist->is_done = $isDone;
        $checklist->done_at = $isDone ? now() : null;
        $checklist->done_by = $isDone ? $user->id : null;

        if (isset($validated['label'])) {
            $checklist->label = $validated['label'];
        }

        if (isset($validated['order_index'])) {
            $checklist->order_index = $validated['order_index'];
        }

        $checklist->save();

        return $this->success(
            $checklist->fresh(['doneBy']),
            $isDone ? 'Checklist selesai dicentang' : 'Centang checklist dibatalkan'
        );
    }

    /**
     * Hapus butir checklist.
     */
    public function destroy(Request $request, string|int $id): JsonResponse
    {
        $checklist = TaskChecklist::find($id);

        if (! $checklist) {
            return $this->error('Item checklist tidak ditemukan', 404);
        }

        $task = $checklist->task;
        if (! $task || ! app(TaskPolicy::class)->executeTask($request->user(), $task)) {
            return $this->error('Anda tidak memiliki hak akses untuk menghapus checklist tugas ini.', 403);
        }

        $checklist->delete();

        return $this->success(null, 'Item checklist berhasil dihapus');
    }
}

