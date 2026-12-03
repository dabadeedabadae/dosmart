<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Когда сотрудник получил ссылку для WhatsApp родственнику. Пусто — письмо ждёт рассылки. */
    public function up(): void
    {
        Schema::table('letters', function (Blueprint $table) {
            $table->timestamp('link_sent_at')->nullable();
        });
        // Письма, по которым ссылку уже выдавали, считаем отправленными.
        DB::table('letters')->where('direction', 'from_prisoner')->whereNotNull('access_token_hash')
            ->update(['link_sent_at' => DB::raw('created_at')]);
    }

    public function down(): void
    {
        Schema::table('letters', fn (Blueprint $table) => $table->dropColumn('link_sent_at'));
    }
};
