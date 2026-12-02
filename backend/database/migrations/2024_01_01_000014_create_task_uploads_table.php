<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('task_uploads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('task_id')->constrained('tasks')->cascadeOnDelete();
            $table->unsignedSmallInteger('version_number')->default(1);
            $table->string('file_url', 255)->nullable();
            $table->string('thumbnail_url', 255)->nullable();
            $table->string('cloud_public_id', 100)->nullable();
            $table->string('file_name', 255)->nullable();
            $table->unsignedInteger('file_size')->nullable();
            $table->string('file_type', 100)->nullable();
            $table->string('source_link', 255)->nullable();
            $table->enum('source_link_type', [
                'canva',
                'figma',
                'google_docs',
                'google_sheets',
                'google_drive',
                'other'
            ])->nullable();
            $table->enum('output_type', [
                'image',
                'pdf',
                'spreadsheet',
                'document',
                'link',
                'other'
            ]);
            $table->text('notes')->nullable();
            $table->boolean('is_final_candidate')->default(true);
            $table->foreignId('uploaded_by')->constrained('users')->cascadeOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('task_uploads');
    }
};

