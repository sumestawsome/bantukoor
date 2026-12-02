<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tasks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ormawa_id')->constrained('ormawas')->cascadeOnDelete();
            $table->enum('type', ['acara', 'divisi'])->default('acara');
            $table->foreignId('event_id')->nullable()->constrained('events')->cascadeOnDelete();
            $table->foreignId('division_id')->nullable()->constrained('divisions')->nullOnDelete();
            $table->string('name', 255);
            $table->text('description')->nullable();
            $table->foreignId('coordinator_id')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('deadline')->nullable()->index();
            $table->enum('priority', ['rendah', 'sedang', 'tinggi', 'kritis'])->default('sedang');
            $table->enum('stage', ['pra_acara', 'pasca_acara'])->default('pra_acara');
            
            $table->enum('status', [
                'belum_dimulai',
                'sedang_dikerjakan',
                'butuh_bantuan',
                'stuck',
                'menunggu_materi',
                'draft_selesai',
                'perlu_revisi',
                'revisi_dikerjakan',
                'menunggu_approval',
                'approved',
                'ditunda'
            ])->default('belum_dimulai')->index();

            $table->enum('approval_status', ['pending', 'approved', 'need_revision'])->default('pending');
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('approved_at')->nullable();
            
            $table->text('revision_notes')->nullable();
            $table->text('stuck_notes')->nullable();
            $table->boolean('is_archived')->default(false)->index();
            
            $table->text('copywriting')->nullable();
            $table->string('result_design_url', 255)->nullable();
            $table->string('source_link', 255)->nullable();

            $table->string('category_key', 50)->nullable();
            $table->string('subcategory_key', 50)->nullable();
            $table->boolean('archive_enabled')->default(true);
            $table->boolean('reference_candidate_enabled')->default(false);
            $table->boolean('requires_file')->default(false);
            $table->boolean('requires_source_link')->default(false);
            $table->enum('data_sensitivity', ['normal', 'internal', 'sensitive'])->default('normal');

            $table->enum('design_kit_source', ['event', 'division', 'manual'])->nullable();
            $table->text('visual_direction_override')->nullable();

            $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tasks');
    }
};

