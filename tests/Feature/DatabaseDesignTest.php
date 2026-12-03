<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class DatabaseDesignTest extends TestCase
{
    use RefreshDatabase;

    public function test_all_eight_tables_exist_after_migrations(): void
    {
        foreach (['users', 'organizations', 'organization_user', 'documents', 'document_chunks', 'conversations', 'messages', 'ai_usage'] as $table) {
            $this->assertTrue(Schema::hasTable($table), "Missing table: {$table}");
        }
    }

    public function test_full_chain_can_be_created_through_relationships(): void
    {
        $user = User::factory()->create();
        $org = Organization::create([
            'name' => 'Acme Support',
            'slug' => 'acme-support',
            'user_id' => $user->id,
        ]);

        // Membership with a role on the pivot.
        $org->users()->attach($user->id, ['role' => 'owner']);
        $this->assertSame('owner', $user->organizations()->first()->pivot->role);
        $this->assertSame('Acme Support', $user->organizations()->first()->name);
        $this->assertSame($user->id, $org->owner->id);

        $document = $org->documents()->create([
            'user_id' => $user->id,
            'title' => 'Returns policy',
            'original_filename' => 'returns.pdf',
            'storage_path' => 'documents/1/returns.pdf',
            'mime_type' => 'application/pdf',
            'size_bytes' => 12345,
        ]);
        // DB default fills `status`; refresh so the model sees it.
        $document->refresh();
        $this->assertSame('pending', $document->status);
        $this->assertSame($org->id, $document->organization_id);
        $this->assertSame($user->id, $document->user->id);

        $chunk = $document->chunks()->create([
            'chunk_index' => 0,
            'content' => 'Returns are accepted within 30 days.',
            'metadata' => ['page' => 1],
        ]);
        $this->assertSame(['page' => 1], $chunk->metadata);
        $this->assertSame($document->id, $chunk->document->id);

        $conversation = $org->conversations()->create([
            'user_id' => $user->id,
            'title' => 'Where is my refund?',
        ]);
        $message = $conversation->messages()->create([
            'role' => 'user',
            'content' => 'Where is my refund?',
        ]);
        $message->conversation->messages()->create([
            'role' => 'assistant',
            'content' => 'Refunds take 3–5 business days.',
        ]);
        $this->assertCount(2, $conversation->messages);
        $this->assertSame($org->id, $conversation->organization_id);

        $usage = $org->aiUsage()->create([
            'user_id' => $user->id,
            'provider' => 'ollama',
            'model' => 'llama3.2',
            'request_type' => 'chat',
            'input_tokens' => 120,
            'output_tokens' => 80,
            'total_tokens' => 200,
            'estimated_cost' => 0.0004,
        ]);
        $this->assertSame(200, $usage->total_tokens);
        $this->assertSame('0.000400', $usage->estimated_cost);
        $this->assertSame($org->id, $usage->organization->id);
    }

    public function test_membership_is_unique_per_organization_and_user(): void
    {
        $user = User::factory()->create();
        $org = Organization::create(['name' => 'Acme', 'slug' => 'acme', 'user_id' => $user->id]);

        $org->users()->attach($user->id, ['role' => 'member']);

        $this->expectException(QueryException::class);
        $org->users()->attach($user->id, ['role' => 'admin']);
    }
}
