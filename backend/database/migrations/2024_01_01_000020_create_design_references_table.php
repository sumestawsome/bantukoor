<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('design_references', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ormawa_id')->nullable()->constrained('ormawas')->nullOnDelete();
            $table->foreignId('division_id')->nullable()->constrained('divisions')->nullOnDelete();
            $table->string('title', 255);
            $table->unsignedSmallInteger('year')->default(2025)->index();
            $table->string('event_name', 150)->nullable();
            $table->string('category', 100)->nullable()->index();
            $table->string('subcategory', 100)->nullable()->index();
            $table->json('keywords')->nullable();
            $table->text('drive_url')->nullable();
            $table->json('color_palette')->nullable();
            $table->text('style_notes')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('design_references');
    }
};

