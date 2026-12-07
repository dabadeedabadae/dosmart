<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Согласие родственника с публичной офертой авансового счёта: когда и с какой редакцией. */
    public function up(): void
    {
        Schema::table('deposit_requests', function (Blueprint $table) {
            $table->timestamp('offer_accepted_at')->nullable();
            $table->string('offer_version', 32)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('deposit_requests', function (Blueprint $table) {
            $table->dropColumn(['offer_accepted_at', 'offer_version']);
        });
    }
};
