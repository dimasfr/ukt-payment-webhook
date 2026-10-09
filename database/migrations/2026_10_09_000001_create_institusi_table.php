<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('institusi', function (Blueprint $table) {
            $table->id();
            $table->string('kode', 32)->unique();
            $table->string('nama');
            // Secret HMAC disimpan terenkripsi (cast "encrypted" di model).
            $table->text('webhook_secret');
            // Hanya hash SHA-256 dari API key yang disimpan.
            $table->string('api_key_hash', 64)->unique();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('institusi');
    }
};
