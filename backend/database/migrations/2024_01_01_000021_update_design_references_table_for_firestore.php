<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('design_references', function (Blueprint $table) {
            if (! Schema::hasColumn('design_references', 'firestore_id')) {
                $table->string('firestore_id', 255)->nullable()->unique()->after('id');
            }
            if (! Schema::hasColumn('design_references', 'division_name')) {
                $table->string('division_name', 150)->nullable()->after('event_name');
            }
            if (! Schema::hasColumn('design_references', 'design_type')) {
                $table->string('design_type', 100)->nullable()->after('division_name');
            }
            if (! Schema::hasColumn('design_references', 'files')) {
                $table->json('files')->nullable()->after('drive_url');
            }
            if (! Schema::hasColumn('design_references', 'thumbnail_url')) {
                $table->text('thumbnail_url')->nullable()->after('files');
            }
            if (! Schema::hasColumn('design_references', 'source')) {
                $table->string('source', 50)->default('Manual')->after('style_notes');
            }
            if (! Schema::hasColumn('design_references', 'pic_name')) {
                $table->string('pic_name', 150)->nullable()->after('source');
            }
        });
    }

    public function down(): void
    {
        Schema::table('design_references', function (Blueprint $table) {
            $cols = ['firestore_id', 'division_name', 'design_type', 'files', 'thumbnail_url', 'source', 'pic_name'];
            foreach ($cols as $col) {
                if (Schema::hasColumn('design_references', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};

