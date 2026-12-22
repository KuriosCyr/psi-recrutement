<?php

use App\Models\Application;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Une seule candidature en ligne active par adresse et par avis. Vide après désistement, anonymisation ou pour un dossier saisi par le RH. */
    public function up(): void
    {
        Schema::table('applications', function (Blueprint $table) {
            $table->string('active_key', 64)->nullable()->after('tracking_token');
        });

        // Dossiers existants : en cas de doublon déjà en base, le plus ancien garde la clé, l'autre reste signalé au RH.
        $seen = [];
        DB::table('applications')->where('source', 'en_ligne')->where('status', '!=', 'desiste')->whereNull('withdrawn_at')
            ->whereNull('anonymized_at')->whereNotNull('email')->orderBy('id')->select(['id', 'job_posting_id', 'email'])
            ->each(function (object $row) use (&$seen) {
                $key = Application::activeKey($row->job_posting_id, $row->email);
                if (! isset($seen[$key])) {
                    $seen[$key] = true;
                    DB::table('applications')->where('id', $row->id)->update(['active_key' => $key]);
                }
            });

        Schema::table('applications', fn (Blueprint $table) => $table->unique('active_key'));
    }

    public function down(): void
    {
        Schema::table('applications', function (Blueprint $table) {
            $table->dropUnique(['active_key']);
            $table->dropColumn('active_key');
        });
    }
};
