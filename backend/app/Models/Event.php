<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;

class Event extends Model
{
    use HasFactory;

    protected $guarded = ['id'];

    protected $casts = [
        'event_date' => 'date',
        'progress_percentage' => 'integer',
    ];

    public function ormawa(): BelongsTo
    {
        return $this->belongsTo(Ormawa::class);
    }

    public function division(): BelongsTo
    {
        return $this->belongsTo(Division::class);
    }

    public function coordinator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'coordinator_id');
    }

    public function secretary(): BelongsTo
    {
        return $this->belongsTo(User::class, 'secretary_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'event_members')
            ->withPivot(['role_in_event', 'sie_name', 'added_by'])
            ->withTimestamps();
    }

    public function eventMembers(): HasMany
    {
        return $this->hasMany(EventMember::class);
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
    }

    public function designSystem(): MorphOne
    {
        return $this->morphOne(DesignSystem::class, 'designable');
    }

    /**
     * Hitung ulang persentase progres tugas approved dari total tugas aktif.
     */
    public function recalculateProgress(): int
    {
        $total = $this->tasks()->where('is_archived', false)->count();
        if ($total === 0) {
            $this->update(['progress_percentage' => 0]);
            return 0;
        }

        $approved = $this->tasks()
            ->where('is_archived', false)
            ->where('status', 'approved')
            ->count();

        $percentage = (int) round(($approved / $total) * 100);
        $this->update(['progress_percentage' => $percentage]);

        return $percentage;
    }
}

