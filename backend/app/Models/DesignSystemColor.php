<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DesignSystemColor extends Model
{
    use HasFactory;

    protected $guarded = ['id'];

    protected $casts = [
        'order_index' => 'integer',
    ];

    public function designSystem(): BelongsTo
    {
        return $this->belongsTo(DesignSystem::class);
    }
}

