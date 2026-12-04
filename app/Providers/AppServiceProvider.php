<?php

namespace App\Providers;

use App\Models\AiUsage;
use App\Models\Conversation;
use App\Models\Document;
use App\Models\Message;
use App\Models\Organization;
use App\Policies\AiUsagePolicy;
use App\Policies\ConversationPolicy;
use App\Policies\DocumentPolicy;
use App\Policies\MessagePolicy;
use App\Policies\OrganizationPolicy;
use App\Services\Ai\AiProvider;
use App\Services\Ai\AiProviderChatAdapter;
use App\Services\Ai\ChatClient;
use App\Services\Ai\FallbackAiProvider;
use App\Services\Ai\MockAiProvider;
use App\Services\Ai\OllamaAiProvider;
use App\Services\Ai\OpenAiAiProvider;
use App\Services\Embeddings\AiProviderEmbeddingAdapter;
use App\Services\Embeddings\EmbeddingProvider;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Day 17 — one unified provider, bound once as a
        // singleton: chat, structured generation and embeddings
        // all come from the same AiProvider, selected by
        // config('ai.provider') ('mock' | 'ollama' | 'openai',
        // default 'mock'). An optional fallback provider
        // (config 'ai.fallback_provider') wraps the primary.
        // No caller type-hints a concrete provider; every
        // provider failure surfaces as AiProviderException.
        $this->app->singleton(AiProvider::class, fn () => $this->makeAiProvider());

        // Day 17 — the two pre-existing contracts are now thin
        // adapters over the unified provider. RagService keeps
        // type-hinting ChatClient, RetrievalService and
        // DocumentProcessingService keep type-hinting
        // EmbeddingProvider, and neither changes when a provider
        // is added or swapped.
        $this->app->bind(EmbeddingProvider::class, fn () => new AiProviderEmbeddingAdapter(app(AiProvider::class)));
        $this->app->bind(ChatClient::class, fn () => new AiProviderChatAdapter(app(AiProvider::class)));
    }

    /**
     * Build the primary provider and wrap it in the configured
     * fallback (if any). Unknown provider names fail loudly
     * with InvalidArgumentException at resolution time.
     */
    protected function makeAiProvider(): AiProvider
    {
        $name = config('ai.provider', 'mock');
        $primary = $this->makeNamedProvider($name);

        $fallbackName = config('ai.fallback_provider');

        if ($fallbackName === null || $fallbackName === '') {
            return $primary;
        }

        if ($fallbackName === $name) {
            throw new \InvalidArgumentException(
                "AI fallback provider must differ from the primary provider '{$name}'."
            );
        }

        return new FallbackAiProvider($primary, $this->makeNamedProvider($fallbackName));
    }

    /**
     * Build one provider by name. Provider-specific code lives
     * only in the provider classes — this method only reads
     * config and passes it in.
     */
    protected function makeNamedProvider(string $name): AiProvider
    {
        return match ($name) {
            'mock' => new MockAiProvider(
                model: config('ai.embeddings.model', 'mock-bow-384'),
                dimensions: (int) config('ai.embeddings.dimensions', 384),
            ),
            'ollama' => new OllamaAiProvider(
                host: config('ai.ollama.host'),
                chatModel: config('ai.ollama.chat_model'),
                embeddingModel: config('ai.ollama.embedding_model'),
                embeddingDimensions: (int) config('ai.ollama.embedding_dimensions'),
                chatTimeout: (int) config('ai.ollama.chat_timeout'),
                embedTimeout: (int) config('ai.ollama.embed_timeout'),
            ),
            'openai' => new OpenAiAiProvider(
                apiKey: (string) config('ai.openai.api_key', ''),
                chatModel: config('ai.openai.chat_model'),
                embeddingModel: config('ai.openai.embedding_model'),
                embeddingDimensions: (int) config('ai.openai.embedding_dimensions'),
                baseUrl: config('ai.openai.base_url'),
                chatTimeout: (int) config('ai.openai.chat_timeout'),
                embedTimeout: (int) config('ai.openai.embed_timeout'),
            ),
            default => throw new \InvalidArgumentException(
                "Unknown AI provider '{$name}'. Supported providers: mock, ollama, openai."
            ),
        };
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Vite::prefetch(concurrency: 3);

        // Day 7: explicit policy registration (do not rely on auto-discovery).
        Gate::policy(Organization::class, OrganizationPolicy::class);

        // Day 8: per-resource policies, registered the same way.
        Gate::policy(Document::class, DocumentPolicy::class);
        Gate::policy(Conversation::class, ConversationPolicy::class);
        Gate::policy(Message::class, MessagePolicy::class);
        Gate::policy(AiUsage::class, AiUsagePolicy::class);

        // Day 23 — named rate limiters (limits in
        // config/rate_limits.php, env-overridable, read at
        // request time so tests can lower them). Keyed per
        // authenticated user; the IP fallback only matters if
        // a route is ever opened to guests. The two ask
        // endpoints share the 'ask' limiter on purpose — a
        // user cannot double their quota by switching between
        // the non-streaming and streaming endpoints.
        RateLimiter::for('ask', fn (Request $request) => Limit::perMinute(
            (int) config('rate_limits.ask_per_minute', 30),
        )->by($request->user()?->id ?? $request->ip()));

        RateLimiter::for('upload', fn (Request $request) => Limit::perMinute(
            (int) config('rate_limits.upload_per_minute', 10),
        )->by($request->user()?->id ?? $request->ip()));

        RateLimiter::for('conversations', fn (Request $request) => Limit::perMinute(
            (int) config('rate_limits.conversations_per_minute', 10),
        )->by($request->user()?->id ?? $request->ip()));

        // Day 46 — guest auth endpoints that do real work
        // (registration creates a user + organization + sends a
        // verification email; password reset creates a token +
        // sends email). Each returns TWO limits: a per-email
        // bucket (the real brake — an attacker rotating IPs or
        // X-Forwarded-For still hits it) and a per-IP bucket
        // (stops naive bulk requests from one source). The
        // throttle middleware enforces the most restrictive one
        // hit. The email is lowercased for a stable key; an
        // empty email keys one shared bucket, which only
        // ever holds invalid requests.
        RateLimiter::for('register', fn (Request $request) => [
            Limit::perMinute(
                (int) config('rate_limits.register_per_minute', 5),
            )->by('register:email:'.Str::lower((string) $request->input('email', ''))),
            Limit::perMinute(
                (int) config('rate_limits.register_per_minute_per_ip', 10),
            )->by('register:ip:'.$request->ip()),
        ]);

        RateLimiter::for('password-reset', fn (Request $request) => [
            Limit::perMinute(
                (int) config('rate_limits.password_reset_per_minute', 5),
            )->by('password-reset:email:'.Str::lower((string) $request->input('email', ''))),
            Limit::perMinute(
                (int) config('rate_limits.password_reset_per_minute_per_ip', 10),
            )->by('password-reset:ip:'.$request->ip()),
        ]);
    }
}
