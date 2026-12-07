<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Голосовое осуждённого родственнику (до 30 с) — уходит в Сойлефон. Строки остаются для расчётов с Сойлефоном. */
    public function up(): void
    {
        Schema::create('voice_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('institution_id')->nullable()->constrained()->nullOnDelete();
            $table->string('prisoner_name');
            $table->string('relative_phone', 30);
            $table->unsignedSmallInteger('duration_sec');
            $table->unsignedInteger('size_bytes');
            $table->longText('audio')->nullable(); // base64 m4a; после доставки удаляем
            $table->string('status', 20)->default('new')->index(); // new, delivered, no_soilephone, failed
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->unsignedBigInteger('soilephone_message_id')->nullable();
            $table->string('last_error')->nullable();
            $table->timestamp('delivered_at')->nullable()->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('voice_messages');
    }
};
