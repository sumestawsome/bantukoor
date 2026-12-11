<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            if (! Schema::hasColumn('tasks', 'pic_id')) {
                $table->foreignId('pic_id')
                    ->nullable()
                    ->after('division_id')
                    ->constrained('users')
                    ->nullOnDelete();
            }

            if (! Schema::hasColumn('tasks', 'redaction_links')) {
                $table->json('redaction_links')->nullable()->after('copywriting');
            }

            if (! Schema::hasColumn('tasks', 'design_ref_links')) {
                $table->json('design_ref_links')->nullable()->after('redaction_links');
            }

            if (! Schema::hasColumn('tasks', 'drive_ref_links')) {
                $table->json('drive_ref_links')->nullable()->after('design_ref_links');
            }

            if (! Schema::hasColumn('tasks', 'color_palette')) {
                $table->json('color_palette')->nullable()->after('drive_ref_links');
            }

            if (! Schema::hasColumn('tasks', 'visual_direction')) {
                $table->text('visual_direction')->nullable()->after('color_palette');
            }

            if (! Schema::hasColumn('tasks', 'category')) {
                $table->string('category', 100)->nullable()->after('visual_direction');
            }

            if (! Schema::hasColumn('tasks', 'subcategory')) {
                $table->string('subcategory', 100)->nullable()->after('category');
            }

            if (! Schema::hasColumn('tasks', 'reference_id')) {
                $table->unsignedBigInteger('reference_id')->nullable()->after('subcategory')->index();
            }
        });

        // Backfill pic_id dari task_pics (primary PIC) untuk data yang sudah ada
        if (DB::getDriverName() === 'mysql') {
            DB::statement('
                UPDATE tasks t
                SET t.pic_id = COALESCE(
                    (SELECT tp.user_id FROM task_pics tp WHERE tp.task_id = t.id AND tp.is_primary = 1 ORDER BY tp.id ASC LIMIT 1),
                    (SELECT tp2.user_id FROM task_pics tp2 WHERE tp2.task_id = t.id ORDER BY tp2.id ASC LIMIT 1)
                )
                WHERE t.pic_id IS NULL
            ');
        }
    }

    public function down(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            if (Schema::hasColumn('tasks', 'pic_id')) {
                $table->dropForeign(['pic_id']);
                $table->dropColumn('pic_id');
            }

            $columns = [
                'redaction_links',
                'design_ref_links',
                'drive_ref_links',
                'color_palette',
                'visual_direction',
                'category',
                'subcategory',
                'reference_id',
            ];

            foreach ($columns as $column) {
                if (Schema::hasColumn('tasks', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};

