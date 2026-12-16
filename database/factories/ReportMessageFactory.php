<?php

namespace Database\Factories;

use App\Models\Report;
use App\Models\ReportMessage;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ReportMessage>
 */
class ReportMessageFactory extends Factory
{
    /**
     * A message from the reporter.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'report_id' => Report::factory(),
            'user_id' => null,
            'from_reporter' => true,
            'body' => fake()->paragraph(),
            'submission_id' => fake()->uuid(),
        ];
    }

    public function fromStaff(?User $user = null): static
    {
        return $this->state(fn (): array => [
            'user_id' => $user ?? User::factory(),
            'from_reporter' => false,
        ]);
    }
}
