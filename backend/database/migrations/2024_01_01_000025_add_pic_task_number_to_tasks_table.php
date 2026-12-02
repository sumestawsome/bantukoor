<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('tasks') && ! Schema::hasColumn('tasks', 'pic_task_number')) {
            Schema::table('tasks', function (Blueprint $table) {
                $table->unsignedInteger('pic_task_number')->nullable()->after('pic_id')->index();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('tasks') && Schema::hasColumn('tasks', 'pic_task_number')) {
            Schema::table('tasks', function (Blueprint $table) {
                $table->dropColumn('pic_task_number');
            });
        }
    }
};
