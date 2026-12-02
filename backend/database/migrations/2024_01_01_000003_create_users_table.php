<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ormawa_id')->nullable()->constrained('ormawas')->cascadeOnDelete();
            $table->unsignedBigInteger('division_id')->nullable();
            $table->string('name', 150);
            $table->string('email', 150)->unique();
            $table->string('password');
            $table->string('whatsapp_number', 30)->nullable()->index();
            $table->enum('global_role', ['super_admin', 'koordinator_divisi', 'koordinator_acara', 'anggota'])->default('anggota');
            $table->string('avatar_url', 255)->nullable();
            $table->boolean('is_active')->default(true);
            $table->string('whatsapp_command_pin', 10)->nullable();
            $table->rememberToken();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('users');
    }
};

