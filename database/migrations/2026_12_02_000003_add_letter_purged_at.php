<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Когда текст и фото письма удалены по сроку хранения (90 дней). Номер, суммы и даты остаются. */
    public function up(): void
    {
        Schema::table('letters', function (Blueprint $table) {
            $table->timestamp('purged_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('letters', fn (Blueprint $table) => $table->dropColumn('purged_at'));
    }
};
