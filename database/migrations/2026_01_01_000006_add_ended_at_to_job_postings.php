<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Date de fin de l'avis (terminé ou annulé) : point de départ de la durée de conservation des dossiers. */
    public function up(): void
    {
        Schema::table('job_postings', function (Blueprint $table) {
            $table->dateTime('ended_at')->nullable()->after('closed_at');
        });

        // Avis déjà finis : le journal d'audit garde la date de leur dernier changement d'étape.
        foreach (DB::table('job_postings')->whereIn('status', ['termine', 'annule'])->get(['id', 'updated_at']) as $posting) {
            $endedAt = DB::table('audit_logs')->where('action', 'avis.etape')->where('subject_type', 'JobPosting')
                ->where('subject_id', $posting->id)->max('created_at');
            DB::table('job_postings')->where('id', $posting->id)->update(['ended_at' => $endedAt ?? $posting->updated_at]);
        }
    }

    public function down(): void
    {
        Schema::table('job_postings', fn (Blueprint $table) => $table->dropColumn('ended_at'));
    }
};
