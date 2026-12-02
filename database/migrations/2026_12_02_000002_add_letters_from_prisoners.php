<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Письма от осуждённых родственникам: сотрудник фотографирует бумажное письмо, родственник платит
     * и читает по секретной ссылке. Только новые колонки: старые письма получают direction = to_prisoner.
     */
    public function up(): void
    {
        Schema::table('letters', function (Blueprint $table) {
            $table->string('direction', 16)->default('to_prisoner');
            // Для писем от осуждённых — кому (родственник); sender_* остаются для писем родственников.
            $table->string('relative_name')->nullable();
            $table->string('relative_phone', 20)->nullable();
            // sha256 секретной ссылки /l/{token}; сам токен не храним.
            $table->string('access_token_hash', 64)->nullable()->unique();
            $table->index(['direction', 'status', 'id']);
        });
    }

    public function down(): void
    {
        Schema::table('letters', function (Blueprint $table) {
            $table->dropIndex(['direction', 'status', 'id']);
            $table->dropUnique(['access_token_hash']);
            $table->dropColumn(['direction', 'relative_name', 'relative_phone', 'access_token_hash']);
        });
    }
};
