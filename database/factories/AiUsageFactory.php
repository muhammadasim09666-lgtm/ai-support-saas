<?php

namespace Database\Factories;

use App\Models\AiUsage;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AiUsage>
 */
class AiUsageFactory extends Factory
{
    public function definition(): array
    {
        return [
            'organization_id' => Organization::factory(),
            'user_id' => User::factory(),
            'provider' => 'test',
            'model' => 'test-model',
            'request_type' => 'chat',
            'input_tokens' => 10,
            'output_tokens' => 5,
            'total_tokens' => 15,
            'estimated_cost' => 0.01,
        ];
    }
}
