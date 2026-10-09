<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tagihan', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institusi_id')->constrained('institusi');
            $table->string('nomor_tagihan', 64);
            $table->string('nim', 32);
            $table->string('semester', 16); // contoh: 2026/1
            $table->unsignedBigInteger('nominal'); // rupiah, integer
            $table->timestampTz('kedaluwarsa_at');
            $table->string('status', 16)->default('belum_bayar');
            $table->timestampTz('dibayar_at')->nullable();
            $table->timestamps();

            $table->unique(['institusi_id', 'nomor_tagihan']);
            $table->unique(['institusi_id', 'nim', 'semester']);
            // Dibutuhkan sebagai target FK komposit dari tabel anak agar tenant selalu konsisten.
            $table->unique(['institusi_id', 'id']);
            $table->index(['institusi_id', 'nim']);
        });

        DB::statement("ALTER TABLE tagihan ADD CONSTRAINT tagihan_status_check CHECK (status IN ('belum_bayar','lunas','kedaluwarsa'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('tagihan');
    }
};
