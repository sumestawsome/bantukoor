<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('whatsapp_logs')) {
            Schema::create('whatsapp_logs', function (Blueprint $table) {
                $table->id();
                $table->string('type', 50)->default('reminder');
                $table->string('milestone', 50)->nullable();
                $table->string('environment', 30)->default('sandbox');
                $table->foreignId('event_id')->nullable()->constrained('events')->nullOnDelete();
                $table->foreignId('division_id')->nullable()->constrained('divisions')->nullOnDelete();
                $table->foreignId('task_id')->nullable()->constrained('tasks')->nullOnDelete();
                $table->string('recipient', 100);
                $table->text('message');
                $table->string('status', 30)->default('sent'); // sent, failed, simulated
                $table->string('provider', 50)->default('fonnte');
                $table->text('response_payload')->nullable();
                $table->timestamp('sent_at')->nullable();
                $table->timestamps();

                $table->index(['task_id', 'milestone', 'sent_at']);
                $table->index(['created_at']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('whatsapp_logs');
    }
};

