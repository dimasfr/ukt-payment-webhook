<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('webhook_log', function (Blueprint $table) {
            $table->id();
            // Nullable: kode institusi pada notifikasi bisa tidak dikenal.
            $table->foreignId('institusi_id')->nullable()->constrained('institusi');
            $table->string('kode_institusi', 64)->nullable(); // apa adanya dari request
            $table->string('event_id', 64)->nullable();
            $table->string('tipe', 32)->nullable();
            $table->text('signature')->nullable();
            $table->boolean('signature_valid')->default(false);
            $table->string('hasil', 32); // diproses | duplikat | diabaikan | anomali | ditolak
            $table->string('keterangan')->nullable();
            $table->longText('raw_body');
            $table->string('ip', 45)->nullable();
            $table->timestamps();

            $table->index(['institusi_id', 'event_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('webhook_log');
    }
};
