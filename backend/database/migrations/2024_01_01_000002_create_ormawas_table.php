<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ormawas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('campus_id')->constrained('campuses')->cascadeOnDelete();
            $table->string('name', 150);
            $table->string('short_name', 50);
            $table->string('slug', 100)->unique();
            $table->enum('type', ['BEM', 'DPM', 'HMJ', 'UKM', 'KOMUNITAS', 'LAINNYA']);
            $table->string('whatsapp_group_id', 100)->nullable();
            $table->string('logo_url', 255)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ormawas');
    }
};

