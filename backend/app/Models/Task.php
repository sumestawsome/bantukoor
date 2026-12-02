<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Task extends Model
{
    use HasFactory;

    protected $guarded = ['id'];

    protected $casts = [
        'deadline' => 'datetime',
        'approved_at' => 'datetime',
        'is_archived' => 'boolean',
        'archive_enabled' => 'boolean',
        'reference_candidate_enabled' => 'boolean',
        'requires_file' => 'boolean',
        'requires_source_link' => 'boolean',
        'redaction_links' => 'array',
        'design_ref_links' => 'array',
        'drive_ref_links' => 'array',
        'color_palette' => 'array',
        'pic_task_number' => 'integer',
    ];

    protected $appends = [
        'risk_status',
    ];

    public function getRiskStatusAttribute(): string
    {
        if (! $this->deadline) {
            return 'Tanpa Tenggat';
        }

        if ($this->status === 'approved') {
            return 'Aman';
        }

        $now = now();
        if ($this->deadline->lt($now)) {
            return 'Overdue';
        }

        if ($this->deadline->lte($now->copy()->addDays(3))) {
            return 'Mepet';
        }

        return 'Aman';
    }

    public function ormawa(): BelongsTo
    {
        return $this->belongsTo(Ormawa::class);
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    public function division(): BelongsTo
    {
        return $this->belongsTo(Division::class);
    }

    public function pic(): BelongsTo
    {
        return $this->belongsTo(User::class, 'pic_id');
    }

    public function coordinator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'coordinator_id');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function pics(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'task_pics')
            ->withPivot('is_primary')
            ->withTimestamps();
    }

    public function taskPics(): HasMany
    {
        return $this->hasMany(TaskPic::class);
    }

    public function checklists(): HasMany
    {
        return $this->hasMany(TaskChecklist::class)->orderBy('order_index');
    }

    public function uploads(): HasMany
    {
        return $this->hasMany(TaskUpload::class)->orderByDesc('version_number');
    }

    public function statusLogs(): HasMany
    {
        return $this->hasMany(TaskStatusLog::class)->latest();
    }

    public function links(): HasMany
    {
        return $this->hasMany(TaskLink::class);
    }

    public function reference(): BelongsTo
    {
        return $this->belongsTo(DesignReference::class, 'reference_id');
    }

    /**
     * Dapatkan nomor urut tugas PIC dalam lingkup acara/divisi, atau buat otomatis jika belum ada.
     */
    public function getOrGeneratePicTaskNumber(): int
    {
        if (! empty($this->pic_task_number)) {
            return (int) $this->pic_task_number;
        }

        if (! $this->pic_id) {
            return (int) $this->id;
        }

        $query = static::where('pic_id', $this->pic_id);
        if ($this->type === 'acara' && $this->event_id) {
            $query->where('event_id', $this->event_id);
        } elseif ($this->division_id) {
            $query->where('division_id', $this->division_id);
        }

        $max = (int) $query->where('id', '!=', $this->id)->max('pic_task_number');
        $number = $max + 1;

        $this->pic_task_number = $number;
        $this->saveQuietly();

        return $number;
    }
}
