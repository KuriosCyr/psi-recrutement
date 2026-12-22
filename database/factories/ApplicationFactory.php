<?php

namespace Database\Factories;

use App\Enums\ApplicationSource;
use App\Enums\ApplicationStatus;
use App\Models\JobPosting;
use Database\Seeders\Support\Benin;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class ApplicationFactory extends Factory
{
    public function definition(): array
    {
        [$first, $last, $gender] = Benin::person();

        return [
            'job_posting_id' => JobPosting::factory(),
            'reference' => 'C-'.Str::upper(Str::random(8)),
            'tracking_token' => Str::random(48),
            'first_name' => $first,
            'last_name' => $last,
            'email' => Str::lower(Str::random(8)).'@exemple.bj',
            'phone' => Benin::phone(),
            'gender' => $gender,
            'city' => Benin::pick(Benin::VILLES),
            'source' => ApplicationSource::EnLigne,
            'status' => ApplicationStatus::Recue,
            'consent_at' => now(),
        ];
    }

    public function status(ApplicationStatus $status): static
    {
        return $this->state(fn () => ['status' => $status]);
    }
}
