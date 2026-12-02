<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('design_systems', function (Blueprint $table) {
            $table->id();
            $table->morphs('designable');
            $table->text('visual_direction')->nullable();
            $table->text('supergraphic_notes')->nullable();
            $table->text('notes_for_team')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('design_systems');
    }
};

