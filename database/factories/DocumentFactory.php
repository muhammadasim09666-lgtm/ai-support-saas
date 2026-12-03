<?php

namespace Database\Factories;

use App\Models\Document;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Document>
 */
class DocumentFactory extends Factory
{
    public function definition(): array
    {
        return [
            'organization_id' => Organization::factory(),
            'user_id' => User::factory(),
            'title' => fake()->sentence(3),
            'original_filename' => 'document.pdf',
            'storage_path' => 'documents/document.pdf',
            'mime_type' => 'application/pdf',
            'size_bytes' => 1024,
            'status' => 'pending',
            'failure_reason' => null,
        ];
    }
}
