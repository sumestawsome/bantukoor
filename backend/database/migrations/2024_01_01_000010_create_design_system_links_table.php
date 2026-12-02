<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('design_system_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('design_system_id')->constrained('design_systems')->cascadeOnDelete();
            $table->enum('category', ['redaction', 'design_reference', 'drive_asset', 'archive_drive']);
            $table->string('label', 150)->nullable();
            $table->text('url');
            $table->enum('service_type', [
                'google_docs',
                'google_drive',
                'canva',
                'figma',
                'pinterest',
                'youtube',
                'other'
            ]);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('design_system_links');
    }
};

