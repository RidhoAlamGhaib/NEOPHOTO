<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;

/**
 * @extends Factory<\App\Models\Employee>
 */
class EmployeeFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'outlet' => fake()->randomElement(['Blok-M', 'Neo Soho', 'Gandaria City', 'Kota Kasablanka']),
            'pin_hash' => Hash::make('123456'),
            'shift_start' => null,
            'late_tolerance_minutes' => 0,
            'is_active' => true,
        ];
    }

    public function withPin(string $pin): static
    {
        return $this->state(fn (): array => ['pin_hash' => Hash::make($pin)]);
    }

    public function shiftStartingAt(string $time, int $toleranceMinutes = 0): static
    {
        return $this->state(fn (): array => [
            'shift_start' => $time,
            'late_tolerance_minutes' => $toleranceMinutes,
        ]);
    }

    public function inactive(): static
    {
        return $this->state(fn (): array => ['is_active' => false]);
    }
}
