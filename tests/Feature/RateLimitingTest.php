<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\Document;
use App\Models\Message;
use App\Models\Organization;
use App\Models\User;
use App\Services\OrganizationContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Day 46 — rate limiting and abuse protection.
 *
 * Covers the Day 45 M-1 fix (login throttle keyed on the email
 * alone, never on the spoofable client IP), the two new guest
 * limiters (register, password-reset), and the proof that the
 * Day 34/39 retry endpoints share the upload/ask buckets
 * instead of getting a second quota.
 */
class RateLimitingTest extends TestCase
{
    use RefreshDatabase;

    private function makeOrg(User $user, string $name, string $role = 'owner'): Organization
    {
        return OrganizationContext::createFor($user, $name, $role);
    }

    private function makeConversation(Organization $org, User $user): Conversation
    {
        return Conversation::factory()->create([
            'organization_id' => $org->id,
            'user_id' => $user->id,
        ]);
    }

    private function failedLogin(string $email, string $forwardedFor): void
    {
        $this->withHeaders(['X-Forwarded-For' => $forwardedFor])
            ->post('/login', [
                'email' => $email,
                'password' => 'wrong-password',
            ])->assertSessionHasErrors('email');
    }

    /**
     * Day 46 (M-1 regression): the login throttle must survive a
     * rotating X-Forwarded-For. Before the fix the key was
     * email|IP, and every new spoofed IP bought a fresh 5/min
     * bucket — unlimited guesses. With the email-only key, the
     * sixth failure is refused no matter what headers arrive.
     */
    public function test_login_throttle_survives_rotating_x_forwarded_for(): void
    {
        $user = User::factory()->create();

        for ($i = 0; $i < 5; $i++) {
            $this->failedLogin($user->email, '203.0.113.'.($i + 1));
        }

        $response = $this->withHeaders(['X-Forwarded-For' => '203.0.113.99'])
            ->post('/login', [
                'email' => $user->email,
                'password' => 'wrong-password',
            ]);

        $response->assertSessionHasErrors('email');
        $this->assertStringContainsString(
            'Too many login attempts',
            session('errors')->get('email')[0]
        );
        $this->assertGuest();
    }

    /**
     * The email-only key cuts both ways, deliberately: buckets
     * are per account, so one email's failures never throttle
     * a different email — even from the same (spoofed) IP.
     */
    public function test_login_throttle_is_per_email_not_per_ip(): void
    {
        $victim = User::factory()->create();
        $other = User::factory()->create();

        for ($i = 0; $i < 5; $i++) {
            $this->failedLogin($victim->email, '203.0.113.'.($i + 1));
        }

        // The victim is throttled; a first failure for another
        // email from the same IP is a plain auth failure, not
        // a throttle refusal.
        $this->withHeaders(['X-Forwarded-For' => '203.0.113.99'])
            ->post('/login', [
                'email' => $victim->email,
                'password' => 'wrong-password',
            ])->assertSessionHasErrors('email');
        $this->assertStringContainsString(
            'Too many login attempts',
            session('errors')->get('email')[0]
        );

        $this->withHeaders(['X-Forwarded-For' => '203.0.113.99'])
            ->post('/login', [
                'email' => $other->email,
                'password' => 'wrong-password',
            ])->assertSessionHasErrors('email');
        $this->assertStringNotContainsString(
            'Too many login attempts',
            session('errors')->get('email')[0]
        );
    }

    /**
     * Registration is unauthenticated and does real work (user +
     * organization + verification email), so it gets a limiter:
     * 5/min per email. The first two attempts fail validation
     * (mismatched password confirmation, so no user is created
     * and nobody is logged in); the third is refused with 429
     * before the controller ever runs.
     */
    public function test_register_is_rate_limited(): void
    {
        config(['rate_limits.register_per_minute' => 2]);

        $attempt = fn () => $this->post('/register', [
            'name' => 'Test User',
            'email' => 'new-user@example.com',
            'password' => 'password',
            'password_confirmation' => 'different-password',
        ]);

        $attempt()->assertSessionHasErrors('password');
        $attempt()->assertSessionHasErrors('password');
        $attempt()->assertStatus(429);

        $this->assertSame(0, User::where('email', 'new-user@example.com')->count());
    }

    /**
     * Forgot-password sends email, so it gets the same shape of
     * limiter: 5/min per email (lowered to 2 here). The third
     * request for the same email is refused with 429.
     */
    public function test_forgot_password_is_rate_limited(): void
    {
        config(['rate_limits.password_reset_per_minute' => 2]);
        Notification::fake();

        $user = User::factory()->create();

        $attempt = fn () => $this->post('/forgot-password', [
            'email' => $user->email,
        ]);

        $attempt()->assertRedirect();
        $attempt()->assertRedirect();
        $attempt()->assertStatus(429);
    }

    /**
     * Day 34's document retry shares the 'upload' bucket with
     * uploads — it dispatches the same heavy work, so it must
     * not buy a second quota. With the upload limit at 1, one
     * upload exhausts the bucket and the retry is refused.
     */
    public function test_document_retry_shares_the_upload_bucket(): void
    {
        config(['rate_limits.upload_per_minute' => 1]);
        Storage::fake('local');
        Queue::fake();

        $user = User::factory()->create();
        $org = $this->makeOrg($user, 'Acme Support');

        $this->actingAs($user)->post(route('documents.store'), [
            'title' => 'Refund policy',
            'file' => UploadedFile::fake()->createWithContent('refund-policy.txt', "Refund policy\n\nWe refund within 30 days.\n"),
        ])->assertRedirect();

        $failed = Document::factory()->create([
            'organization_id' => $org->id,
            'user_id' => $user->id,
            'title' => 'Failed doc',
            'status' => 'failed',
            'failure_reason' => 'Stored file not found for document.',
        ]);

        $this->actingAs($user)
            ->post(route('documents.retry', $failed))
            ->assertStatus(429);

        $this->assertSame('failed', $failed->fresh()->status);
    }

    /**
     * Day 39's chat retry shares the 'ask' bucket with the two
     * ask endpoints. With the ask limit at 1, one ask exhausts
     * the bucket and the retry is refused — the unanswered
     * message is real, so without the throttle this request
     * would have succeeded.
     */
    public function test_chat_retry_shares_the_ask_bucket(): void
    {
        config(['rate_limits.ask_per_minute' => 1]);

        $user = User::factory()->create();
        $org = $this->makeOrg($user, 'Acme Support');
        $conversation = $this->makeConversation($org, $user);

        $this->actingAs($user)
            ->postJson(route('conversations.messages.store', $conversation), [
                'message' => 'how do I get a refund',
            ])->assertCreated();

        $unanswered = Message::factory()->create([
            'conversation_id' => $conversation->id,
            'role' => 'user',
            'content' => 'what is the refund window',
        ]);

        $this->actingAs($user)
            ->postJson(route('conversations.messages.retry', [$conversation, $unanswered]))
            ->assertStatus(429);

        $this->assertSame(1, Message::where('role', 'assistant')->count());
    }
}
