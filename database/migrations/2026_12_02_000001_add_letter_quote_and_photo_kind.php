<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Разбивка цены письма на момент создания (листы и фото) и тип фото.
     * Только новые колонки со значениями по умолчанию: старый код их не замечает.
     */
    public function up(): void
    {
        Schema::table('letters', function (Blueprint $table) {
            $table->unsignedSmallInteger('sheets')->default(0);
            $table->unsignedSmallInteger('photos_count')->default(0);
        });
        Schema::table('letter_photos', function (Blueprint $table) {
            // letter_page — страница рукописного письма; photo — фото для близкого.
            $table->string('kind', 16)->default('photo');
        });
        // Старые письма: число фото из таблицы фото, один лист, если есть текст.
        DB::table('letters')->update([
            'photos_count' => DB::raw('(select count(*) from letter_photos where letter_photos.letter_id = letters.id)'),
            'sheets' => DB::raw("case when body <> '' then 1 else 0 end"),
        ]);
    }

    public function down(): void
    {
        Schema::table('letter_photos', fn (Blueprint $table) => $table->dropColumn('kind'));
        Schema::table('letters', fn (Blueprint $table) => $table->dropColumn(['sheets', 'photos_count']));
    }
};
