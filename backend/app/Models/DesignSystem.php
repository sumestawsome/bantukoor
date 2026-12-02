<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class DesignSystem extends Model
{
    use HasFactory;

    protected $guarded = ['id'];

    public function designable(): MorphTo
    {
        return $this->morphTo();
    }

    public function colors(): HasMany
    {
        return $this->hasMany(DesignSystemColor::class)->orderBy('order_index');
    }

    public function links(): HasMany
    {
        return $this->hasMany(DesignSystemLink::class);
    }
}

