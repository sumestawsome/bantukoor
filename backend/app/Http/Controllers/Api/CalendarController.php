<?php

namespace App\Http\Controllers\Api;

use App\Models\Division;
use App\Models\Event;
use App\Models\EventMember;
use App\Models\Task;
use App\Models\User;
use App\Services\WhatsappMessageTemplates;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CalendarController extends BaseController
{
    private const GLOBAL_MANAGERS = [
        'super_admin',
        'koordinator_divisi',
        'sekretaris_divisi',
    ];

    /**
     * Endpoint kalender terpusat berbasis rentang tanggal WITA (Asia/Makassar) & RBAC.
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $validated = $request->validate([
            'start' => 'nullable|date_format:Y-m-d',
            'end' => 'nullable|date_format:Y-m-d',
            'event_id' => 'nullable|integer|exists:events,id',
            'division_id' => 'nullable|integer|exists:divisions,id',
            'pic_id' => 'nullable|integer|exists:users,id',
            'status' => 'nullable|string|max:50',
            'priority' => 'nullable|in:rendah,sedang,tinggi,kritis',
        ]);

        $nowWita = Carbon::now('Asia/Makassar');
        $startWita = ! empty($validated['start'])
            ? Carbon::createFromFormat('Y-m-d', $validated['start'], 'Asia/Makassar')->startOfDay()
            : $nowWita->copy()->startOfMonth()->startOfDay();
        $endWita = ! empty($validated['end'])
            ? Carbon::createFromFormat('Y-m-d', $validated['end'], 'Asia/Makassar')->endOfDay()
            : $startWita->copy()->endOfMonth()->endOfDay();

        if ($endWita->lt($startWita)) {
            $endWita = $startWita->copy()->endOfMonth()->endOfDay();
        }
        // Batasi rentang maksimal 95 hari agar query tetap terindeks dan ringan
        if ($startWita->diffInDays($endWita) > 95) {
            $endWita = $startWita->copy()->addDays(95)->endOfDay();
        }

        $rangeStartUtc = $startWita->copy()->utc();
        $rangeEndUtc = $endWita->copy()->utc();

        $isGlobalManager = in_array($user->global_role, self::GLOBAL_MANAGERS, true);
        $allowedEventIds = $this->resolveAccessibleEventIds($user, $isGlobalManager);

        // 1. Tugas dengan deadline dalam rentang kalender
        $taskBaseQuery = Task::with([
            'pic:id,name,whatsapp_number,avatar_url',
            'pics:id,name,whatsapp_number,avatar_url',
            'event:id,name,event_date,status,division_id',
            'division:id,name,slug',
            'coordinator:id,name',
        ])
            ->withCount([
                'checklists as checklists_total',
                'checklists as checklists_done' => fn ($q) => $q->where('is_done', true),
            ])
            ->where('is_archived', false);

        $this->applyTaskScopeAndFilters($taskBaseQuery, $user, $isGlobalManager, $allowedEventIds, $validated);

        $scheduledTasks = (clone $taskBaseQuery)
            ->whereNotNull('deadline')
            ->whereBetween('deadline', [$rangeStartUtc, $rangeEndUtc])
            ->orderBy('deadline', 'asc')
            ->limit(250)
            ->get()
            ->map(fn (Task $t) => $this->serializeCalendarTask($t, $nowWita))
            ->values();

        // 2. Tugas tanpa deadline dipisahkan agar tidak mengotori sel kalender
        $noDeadlineQuery = (clone $taskBaseQuery)->whereNull('deadline');
        $noDeadlineCount = (clone $noDeadlineQuery)->count();
        $noDeadlineTasks = $noDeadlineQuery
            ->orderByDesc('updated_at')
            ->limit(30)
            ->get()
            ->map(fn (Task $t) => $this->serializeCalendarTask($t, $nowWita))
            ->values();

        // 3. Acara kepanitiaan pada rentang tanggal kalender
        $eventsQuery = Event::with(['division:id,name', 'coordinator:id,name'])
            ->whereBetween('event_date', [$startWita->format('Y-m-d'), $endWita->format('Y-m-d')]);

        if (! $isGlobalManager && $allowedEventIds !== null) {
            $eventsQuery->whereIn('id', $allowedEventIds ?: [0]);
        }
        if (! empty($validated['event_id'])) {
            $eventsQuery->where('id', (int) $validated['event_id']);
        }
        if (! empty($validated['division_id'])) {
            $eventsQuery->where('division_id', (int) $validated['division_id']);
        }

        $eventsInRange = $eventsQuery
            ->orderBy('event_date', 'asc')
            ->get()
            ->map(fn (Event $ev) => [
                'id' => $ev->id,
                'name' => $ev->name,
                'event_date_ymd' => $ev->event_date?->timezone('Asia/Makassar')->format('Y-m-d'),
                'status' => $ev->status,
                'progress_percentage' => $ev->progress_percentage,
                'division_id' => $ev->division_id,
                'division_name' => $ev->division?->name,
                'coordinator_name' => $ev->coordinator?->name,
            ])
            ->values();

        // 4. Filter options sesuai RBAC
        $filterEventsQuery = Event::select(['id', 'name', 'event_date', 'division_id'])->orderBy('event_date', 'asc');
        if (! $isGlobalManager && $allowedEventIds !== null) {
            $filterEventsQuery->whereIn('id', $allowedEventIds ?: [0]);
        }

        $divisions = Division::select(['id', 'name', 'slug'])->orderBy('name')->get();

        $picsQuery = User::select(['id', 'name', 'global_role', 'division_id'])
            ->where('is_active', true)
            ->orderBy('name');
        if (! $isGlobalManager) {
            if ($user->global_role === 'koordinator_acara' && ! empty($allowedEventIds)) {
                $memberUserIds = EventMember::whereIn('event_id', $allowedEventIds)->pluck('user_id')->push($user->id)->unique()->all();
                $picsQuery->whereIn('id', $memberUserIds);
            } else {
                $picsQuery->where('id', $user->id);
            }
        }

        return $this->success([
            'range' => [
                'start' => $startWita->format('Y-m-d'),
                'end' => $endWita->format('Y-m-d'),
            ],
            'today_wita' => $nowWita->format('Y-m-d'),
            'tasks' => $scheduledTasks,
            'events' => $eventsInRange,
            'no_deadline_tasks' => $noDeadlineTasks,
            'no_deadline_count' => $noDeadlineCount,
            'filter_options' => [
                'events' => $filterEventsQuery->get(),
                'divisions' => $divisions,
                'pics' => $picsQuery->get(),
            ],
        ], 'Data kalender berhasil dimuat');
    }

    private function resolveAccessibleEventIds(User $user, bool $isGlobalManager): ?array
    {
        if ($isGlobalManager) {
            return null;
        }

        $memberEventIds = EventMember::where('user_id', $user->id)->pluck('event_id')->all();
        $ownedEventIds = Event::where(function ($q) use ($user) {
            $q->where('coordinator_id', $user->id)
                ->orWhere('secretary_id', $user->id)
                ->orWhere('created_by', $user->id);
        })->pluck('id')->all();

        return array_values(array_unique(array_merge($memberEventIds, $ownedEventIds)));
    }

    private function applyTaskScopeAndFilters(
        $query,
        User $user,
        bool $isGlobalManager,
        ?array $allowedEventIds,
        array $filters
    ): void {
        if (! $isGlobalManager) {
            $query->where(function ($q) use ($user, $allowedEventIds) {
                $q->where('pic_id', $user->id)
                    ->orWhereHas('pics', fn ($pq) => $pq->where('users.id', $user->id));
                if (! empty($allowedEventIds)) {
                    $q->orWhereIn('event_id', $allowedEventIds);
                }
                if ($user->division_id && $user->global_role === 'anggota') {
                    $q->orWhere(function ($dq) use ($user) {
                        $dq->where('type', 'divisi')->where('division_id', $user->division_id);
                    });
                }
            });
        }

        if (! empty($filters['event_id'])) {
            $query->where('event_id', (int) $filters['event_id']);
        }
        if (! empty($filters['division_id'])) {
            $query->where('division_id', (int) $filters['division_id']);
        }
        if (! empty($filters['pic_id'])) {
            $picId = (int) $filters['pic_id'];
            $query->where(function ($q) use ($picId) {
                $q->where('pic_id', $picId)
                    ->orWhereHas('pics', fn ($pq) => $pq->where('users.id', $picId));
            });
        }
        if (! empty($filters['status'])) {
            if ($filters['status'] === 'overdue') {
                $query->whereNotNull('deadline')
                    ->where('deadline', '<', now())
                    ->where('status', '!=', 'approved');
            } else {
                $query->where('status', $filters['status']);
            }
        }
        if (! empty($filters['priority'])) {
            $query->where('priority', $filters['priority']);
        }
    }

    private function serializeCalendarTask(Task $task, Carbon $nowWita): array
    {
        $deadlineWita = $task->deadline?->copy()->timezone('Asia/Makassar');
        $isOverdue = $task->deadline !== null
            && $task->status !== 'approved'
            && $task->deadline->lt($nowWita);

        return [
            'id' => $task->id,
            'name' => $task->name,
            'type' => $task->type,
            'status' => $task->status,
            'priority' => $task->priority,
            'approval_status' => $task->approval_status,
            'deadline' => $task->deadline?->toIso8601String(),
            'deadline_wita_date' => $deadlineWita?->format('Y-m-d'),
            'deadline_wita_time' => $deadlineWita?->format('H:i'),
            'is_overdue' => $isOverdue,
            'event_id' => $task->event_id,
            'event' => $task->event,
            'division_id' => $task->division_id,
            'division' => $task->division,
            'pic_id' => $task->pic_id,
            'pic' => $task->pic,
            'pics' => $task->pics,
            'coordinator' => $task->coordinator,
            'checklists_total' => (int) ($task->checklists_total ?? 0),
            'checklists_done' => (int) ($task->checklists_done ?? 0),
            'workspace_url' => WhatsappMessageTemplates::buildTaskWorkspaceUrl($task, false),
        ];
    }
}
