<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<\App\Models\Attendance>
 */
class AttendanceFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory()->state([
                'role' => User::ROLE_KARYAWAN,
                'outlet' => 'Blok-M',
            ]),
            'outlet' => 'Blok-M',
            'clock_in_at' => now()->subHours(8),
            'clock_in_lat' => -6.2443,
            'clock_in_lng' => 106.8003,
            'clock_in_accuracy' => 20,
            'clock_out_at' => null,
            'late_minutes' => null,
        ];
    }
}
