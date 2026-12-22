<?php

namespace Database\Factories;

use Database\Seeders\Support\Benin;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class CandidateFactory extends Factory
{
    protected static ?string $password;

    public function definition(): array
    {
        [$first, $last, $gender] = Benin::person();

        return [
            'first_name' => $first,
            'last_name' => $last,
            'email' => Str::lower(Str::random(8)).'@exemple.bj',
            'phone' => Benin::phone(),
            'gender' => $gender,
            'city' => Benin::pick(Benin::VILLES),
            'nationality' => 'Béninoise',
            'password' => static::$password ??= Hash::make('password'),
            'email_verified_at' => now(),
            'consent_at' => now(),
            'consent_version' => '2026-01',
        ];
    }

    public function unverified(): static
    {
        return $this->state(fn () => ['email_verified_at' => null]);
    }
}
