<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('design_system_colors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('design_system_id')->constrained('design_systems')->cascadeOnDelete();
            $table->string('hex_code', 10);
            $table->string('color_name', 50)->nullable();
            $table->unsignedTinyInteger('order_index')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('design_system_colors');
    }
};

