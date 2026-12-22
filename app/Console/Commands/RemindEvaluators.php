<?php

namespace App\Console\Commands;

use App\Enums\PostingStatus;
use App\Models\JobPosting;
use App\Models\Setting;
use App\Services\ScreeningService;
use Illuminate\Console\Command;

class RemindEvaluators extends Command
{
    protected $signature = 'recrutement:relancer-evaluateurs';

    protected $description = 'Relance par e-mail les membres de comité en retard dans leurs évaluations';

    public function handle(ScreeningService $screening): int
    {
        $days = (int) Setting::get('delai_relance_jours');
        $sent = 0;
        foreach (JobPosting::query()->where('status', PostingStatus::Preselection)->get() as $posting) {
            $sent += $screening->remindLate($posting, $days);
        }
        $this->info("{$sent} membre(s) relancé(s).");

        return self::SUCCESS;
    }
}
