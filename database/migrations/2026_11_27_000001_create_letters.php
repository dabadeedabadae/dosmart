<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Письма от родственников: родственник пишет на сайте и оплачивает, DoSmart печатает
     * и передаёт в администрацию учреждения. Фото хранятся в базе (попадают в ночные копии, не видны по ссылке).
     * settings — настройки, которые меняют в админке (цена письма).
     */
    public function up(): void
    {
        Schema::create('settings', function (Blueprint $table) {
            $table->string('key', 64)->primary();
            $table->text('value')->nullable();
            $table->timestamps();
        });
        Schema::create('letters', function (Blueprint $table) {
            $table->id();
            $table->foreignId('prisoner_id')->constrained()->restrictOnDelete();
            $table->string('sender_name');
            $table->string('sender_phone', 20);
            $table->text('body');
            $table->unsignedBigInteger('price_minor');
            $table->string('status', 16)->default('new');
            $table->string('payment_reference', 100)->nullable()->unique();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('printed_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->string('reject_reason')->nullable();
            $table->foreignId('handled_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('consented_at');
            $table->timestamps();
            $table->index(['status', 'id']);
        });
        Schema::create('letter_photos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('letter_id')->constrained()->cascadeOnDelete();
            $table->string('mime', 32);
            $table->longText('data');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('letter_photos');
        Schema::dropIfExists('letters');
        Schema::dropIfExists('settings');
    }
};
