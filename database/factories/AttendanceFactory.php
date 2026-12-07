<?php

namespace Database\Factories;

use App\Models\Employee;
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
        $clockInAt = now()->subHours(8);

        return [
            'employee_id' => Employee::factory(),
            'clock_in_at' => $clockInAt,
            'clock_in_lat' => -6.2443,
            'clock_in_lng' => 106.8003,
            'clock_in_accuracy' => 20,
            'clock_out_at' => null,
            'late_minutes' => null,
        ];
    }

    public function closed(): static
    {
        return $this->state(fn (array $attributes): array => [
            'clock_out_at' => \Illuminate\Support\Carbon::parse($attributes['clock_in_at'])->addHours(8),
            'clock_out_lat' => -6.2443,
            'clock_out_lng' => 106.8003,
            'clock_out_accuracy' => 20,
        ]);
    }
}
