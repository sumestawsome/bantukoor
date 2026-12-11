<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            if (! Schema::hasIndex('tasks', 'tasks_active_event_status_idx')) {
                $table->index(['is_archived', 'event_id', 'status'], 'tasks_active_event_status_idx');
            }
            if (! Schema::hasIndex('tasks', 'tasks_active_deadline_idx')) {
                $table->index(['is_archived', 'deadline'], 'tasks_active_deadline_idx');
            }
        });

        Schema::table('task_status_logs', function (Blueprint $table) {
            if (! Schema::hasIndex('task_status_logs', 'task_status_logs_task_id_id_idx')) {
                $table->index(['task_id', 'id'], 'task_status_logs_task_id_id_idx');
            }
        });

        Schema::table('whatsapp_logs', function (Blueprint $table) {
            if (! Schema::hasIndex('whatsapp_logs', 'whatsapp_logs_antispam_idx')) {
                $table->index(['task_id', 'type', 'milestone', 'created_at'], 'whatsapp_logs_antispam_idx');
            }
        });
    }

    public function down(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            if (Schema::hasIndex('tasks', 'tasks_active_event_status_idx')) {
                $table->dropIndex('tasks_active_event_status_idx');
            }
            if (Schema::hasIndex('tasks', 'tasks_active_deadline_idx')) {
                $table->dropIndex('tasks_active_deadline_idx');
            }
        });

        Schema::table('task_status_logs', function (Blueprint $table) {
            if (Schema::hasIndex('task_status_logs', 'task_status_logs_task_id_id_idx')) {
                $table->dropIndex('task_status_logs_task_id_id_idx');
            }
        });

        Schema::table('whatsapp_logs', function (Blueprint $table) {
            if (Schema::hasIndex('whatsapp_logs', 'whatsapp_logs_antispam_idx')) {
                $table->dropIndex('whatsapp_logs_antispam_idx');
            }
        });
    }
};
