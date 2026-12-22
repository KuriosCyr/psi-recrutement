<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('job_postings', function (Blueprint $table) {
            // Première note saisie : les poids et seuils de l'avis sont figés dans « settings ».
            $table->dateTime('rules_locked_at')->nullable()->after('grid_locked_at');
        });
    }

    public function down(): void
    {
        Schema::table('job_postings', fn (Blueprint $table) => $table->dropColumn('rules_locked_at'));
    }
};
