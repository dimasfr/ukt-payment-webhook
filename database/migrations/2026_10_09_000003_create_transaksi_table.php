<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('transaksi', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('institusi_id');
            $table->unsignedBigInteger('tagihan_id');
            $table->string('event_id', 64); // kunci idempotensi dari gateway
            $table->string('tipe', 32); // payment.success | payment.expired
            $table->unsignedBigInteger('nominal')->nullable();
            $table->string('status_sebelum', 16);
            $table->string('status_sesudah', 16);
            $table->string('catatan')->nullable(); // anomali, mis. dibayar_setelah_kedaluwarsa
            $table->timestampTz('terjadi_at')->nullable(); // waktu kejadian menurut gateway
            $table->timestamps();

            $table->unique(['institusi_id', 'event_id']);
            $table->index(['institusi_id', 'tagihan_id']);

            // FK komposit: transaksi tidak bisa menunjuk tagihan milik institusi lain.
            $table->foreign(['institusi_id', 'tagihan_id'])
                ->references(['institusi_id', 'id'])->on('tagihan');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('transaksi');
    }
};
