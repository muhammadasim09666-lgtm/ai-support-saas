<?php

namespace Tests\Feature;

use App\Services\Ai\AiProvider;
use App\Services\Ai\AiProviderChatAdapter;
use App\Services\Ai\AiProviderException;
use App\Services\Ai\ChatClient;
use App\Services\Ai\FallbackAiProvider;
use App\Services\Ai\MockAiProvider;
use App\Services\Ai\OllamaAiProvider;
use App\Services\Ai\OpenAiAiProvider;
use App\Services\Ai\TokenUsage;
use App\Services\Embeddings\AiProviderEmbeddingAdapter;
use App\Services\Embeddings\EmbeddingProvider;
use App\Services\RagService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Day 17 — AI provider abstraction.
 *
 * NO real HTTP calls happen anywhere in this file: every
 * provider test runs against Http::fake responses. Fake API
 * keys ('test-key') are used only for request-shape assertions
 * — never a real key, never in code or config.
 */
class AiProvidersTest extends TestCase
{
    // -- Ollama ---------------------------------------------------

    public function test_ollama_chat_parses_content_and_sends_expected_request(): void
    {
        Http::fake([
            'http://127.0.0.1:11434/api/chat' => Http::response([
                'message' => ['role' => 'assistant', 'content' => 'Hello there'],
                'done' => true,
            ], 200),
        ]);

        $provider = new OllamaAiProvider('http://127.0.0.1:11434');

        $this->assertSame('Hello there', $provider->chat('Be helpful.', 'Hi'));

        Http::assertSent(function ($request) {
            return $request->url() === 'http://127.0.0.1:11434/api/chat'
                && $request['model'] === 'llama3.1'
                && $request['stream'] === false
                && $request['messages'][0] === ['role' => 'system', 'content' => 'Be helpful.']
                && $request['messages'][1] === ['role' => 'user', 'content' => 'Hi'];
        });
    }

    public function test_ollama_embed_returns_vector_of_expected_dimensions(): void
    {
        Http::fake([
            'http://127.0.0.1:11434/api/embed' => Http::response([
                'embeddings' => [$this->vector(768)],
            ], 200),
        ]);

        $provider = new OllamaAiProvider('http://127.0.0.1:11434');

        $vector = $provider->embed('Refund policy');

        $this->assertCount(768, $vector);
        $this->assertSame('nomic-embed-text', $provider->embeddingModel());
        $this->assertSame(768, $provider->embeddingDimensions());

        Http::assertSent(function ($request) {
            return $request->url() === 'http://127.0.0.1:11434/api/embed'
                && $request['model'] === 'nomic-embed-text'
                && $request['input'] === ['Refund policy'];
        });
    }

    public function test_ollama_embed_many_preserves_order_and_keys(): void
    {
        $first = $this->vector(768, 0.01);
        $second = $this->vector(768, 0.02);

        Http::fake([
            'http://127.0.0.1:11434/api/embed' => Http::response([
                'embeddings' => [$first, $second],
            ], 200),
        ]);

        $provider = new OllamaAiProvider('http://127.0.0.1:11434');

        $vectors = $provider->embedMany(['a' => 'First text', 'b' => 'Second text']);

        $this->assertSame(['a', 'b'], array_keys($vectors));
        $this->assertSame($first, $vectors['a']);
        $this->assertSame($second, $vectors['b']);
    }

    public function test_ollama_generate_structured_returns_decoded_json_and_uses_json_mode(): void
    {
        Http::fake([
            'http://127.0.0.1:11434/api/chat' => Http::response([
                'message' => ['role' => 'assistant', 'content' => '{"answer":"Refunds take 5 days.","confidence":0.9}'],
                'done' => true,
            ], 200),
        ]);

        $provider = new OllamaAiProvider('http://127.0.0.1:11434');

        $result = $provider->generateStructured('System.', 'When is my refund?', [
            'type' => 'object',
            'properties' => [
                'answer' => ['type' => 'string'],
                'confidence' => ['type' => 'number'],
            ],
        ]);

        $this->assertSame(['answer' => 'Refunds take 5 days.', 'confidence' => 0.9], $result);

        Http::assertSent(function ($request) {
            return $request['format'] === 'json'
                && str_contains($request['messages'][1]['content'], 'JSON Schema');
        });
    }

    public function test_ollama_connection_failure_throws_provider_exception(): void
    {
        Http::fake(function () {
            throw new ConnectionException('cURL error 7: Failed to connect to 127.0.0.1');
        });

        $provider = new OllamaAiProvider('http://127.0.0.1:11434');

        $this->expectException(AiProviderException::class);
        $this->expectExceptionMessageMatches('/Ollama.*Is Ollama running/');

        $provider->chat('System.', 'Hi');
    }

    public function test_ollama_server_error_throws_provider_exception(): void
    {
        Http::fake([
            'http://127.0.0.1:11434/api/chat' => Http::response('model not found', 404),
        ]);

        $provider = new OllamaAiProvider('http://127.0.0.1:11434');

        $this->expectException(AiProviderException::class);
        $this->expectExceptionMessageMatches('/Ollama.*404/');

        $provider->chat('System.', 'Hi');
    }

    public function test_ollama_malformed_response_throws_provider_exception(): void
    {
        Http::fake([
            'http://127.0.0.1:11434/api/chat' => Http::response(['done' => true], 200),
        ]);

        $provider = new OllamaAiProvider('http://127.0.0.1:11434');

        $this->expectException(AiProviderException::class);
        $this->expectExceptionMessageMatches('/no message content/');

        $provider->chat('System.', 'Hi');
    }

    public function test_ollama_wrong_dimension_embedding_throws_provider_exception(): void
    {
        Http::fake([
            'http://127.0.0.1:11434/api/embed' => Http::response([
                'embeddings' => [$this->vector(384)],
            ], 200),
        ]);

        $provider = new OllamaAiProvider('http://127.0.0.1:11434');

        $this->expectException(AiProviderException::class);
        $this->expectExceptionMessageMatches('/384-dimensional.*expected 768/');

        $provider->embed('Refund policy');
    }

    // -- OpenAI ---------------------------------------------------

    public function test_openai_chat_sends_auth_header_and_parses_content(): void
    {
        Http::fake([
            'https://api.openai.com/v1/chat/completions' => Http::response([
                'choices' => [['message' => ['role' => 'assistant', 'content' => 'Hello from OpenAI']]],
            ], 200),
        ]);

        $provider = new OpenAiAiProvider('test-key');

        $this->assertSame('Hello from OpenAI', $provider->chat('Be helpful.', 'Hi'));

        Http::assertSent(function ($request) {
            return $request->url() === 'https://api.openai.com/v1/chat/completions'
                && $request->hasHeader('Authorization', 'Bearer test-key')
                && $request['model'] === 'gpt-4o-mini'
                && $request['messages'][0] === ['role' => 'system', 'content' => 'Be helpful.'];
        });
    }

    public function test_openai_embed_parses_data_embeddings(): void
    {
        Http::fake([
            'https://api.openai.com/v1/embeddings' => Http::response([
                'data' => [['embedding' => $this->vector(1536), 'index' => 0]],
            ], 200),
        ]);

        $provider = new OpenAiAiProvider('test-key');

        $vector = $provider->embed('Refund policy');

        $this->assertCount(1536, $vector);
        $this->assertSame('text-embedding-3-small', $provider->embeddingModel());

        Http::assertSent(function ($request) {
            return $request->hasHeader('Authorization', 'Bearer test-key')
                && $request['model'] === 'text-embedding-3-small'
                && $request['input'] === ['Refund policy'];
        });
    }

    public function test_openai_generate_structured_uses_json_object_format(): void
    {
        Http::fake([
            'https://api.openai.com/v1/chat/completions' => Http::response([
                'choices' => [['message' => ['role' => 'assistant', 'content' => '{"answer":"Refunds take 5 days."}']]],
            ], 200),
        ]);

        $provider = new OpenAiAiProvider('test-key');

        $result = $provider->generateStructured('System.', 'When is my refund?', [
            'type' => 'object',
            'properties' => ['answer' => ['type' => 'string']],
        ]);

        $this->assertSame(['answer' => 'Refunds take 5 days.'], $result);

        Http::assertSent(function ($request) {
            return $request['response_format'] === ['type' => 'json_object'];
        });
    }

    public function test_openai_without_key_throws_before_any_http_call(): void
    {
        $this->expectException(AiProviderException::class);
        $this->expectExceptionMessageMatches('/OpenAI API key is not configured/');

        new OpenAiAiProvider('');

        // Unreachable if the constructor throws — the point is
        // that no request could ever have been attempted.
        Http::assertNothingSent();
    }

    public function test_openai_container_resolution_without_key_throws_and_sends_nothing(): void
    {
        config()->set('ai.provider', 'openai');
        config()->set('ai.openai.api_key', null);

        $this->expectException(AiProviderException::class);
        $this->expectExceptionMessageMatches('/OpenAI API key is not configured/');

        try {
            app(AiProvider::class);
        } finally {
            Http::assertNothingSent();
        }
    }

    // -- Selection + fallback -------------------------------------

    public function test_unknown_provider_throws(): void
    {
        config()->set('ai.provider', 'bogus');

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/Unknown AI provider/');

        app(AiProvider::class);
    }

    public function test_fallback_provider_must_differ_from_primary(): void
    {
        config()->set('ai.provider', 'mock');
        config()->set('ai.fallback_provider', 'mock');

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/fallback provider must differ/');

        app(AiProvider::class);
    }

    public function test_fallback_uses_fallback_when_primary_fails(): void
    {
        $fallback = new FallbackAiProvider(
            $this->failingProvider(),
            new MockAiProvider,
        );

        // The mock fallback has no context to quote, so it
        // answers with the fixed don't-know text.
        $this->assertSame(
            RagService::DONT_KNOW,
            $fallback->chat('System.', 'Question: hi')
        );
    }

    public function test_fallback_surfaces_exception_when_both_fail(): void
    {
        $fallback = new FallbackAiProvider(
            $this->failingProvider('primary'),
            $this->failingProvider('secondary'),
        );

        $this->expectException(AiProviderException::class);
        $this->expectExceptionMessageMatches("/primary.*failed and fallback 'secondary' also failed/");

        $fallback->chat('System.', 'Hi');
    }

    public function test_fallback_applied_from_config(): void
    {
        Http::fake([
            'http://127.0.0.1:11434/api/chat' => Http::response('model not found', 404),
        ]);

        config()->set('ai.provider', 'ollama');
        config()->set('ai.fallback_provider', 'mock');

        $provider = app(AiProvider::class);

        $this->assertInstanceOf(FallbackAiProvider::class, $provider);

        // Primary (Ollama) 404s; the mock fallback answers.
        $this->assertSame(
            RagService::DONT_KNOW,
            $provider->chat('System.', 'Question: hi')
        );
    }

    public function test_no_fallback_configured_surfaces_primary_failure(): void
    {
        Http::fake([
            'http://127.0.0.1:11434/api/chat' => Http::response('model not found', 404),
        ]);

        config()->set('ai.provider', 'ollama');
        config()->set('ai.fallback_provider', null);

        $provider = app(AiProvider::class);

        $this->assertNotInstanceOf(FallbackAiProvider::class, $provider);

        $this->expectException(AiProviderException::class);

        $provider->chat('System.', 'Hi');
    }

    // -- Mock provider + adapters ---------------------------------

    public function test_mock_provider_implements_full_interface(): void
    {
        $provider = new MockAiProvider;

        $this->assertSame('mock', $provider->name());
        $this->assertSame('mock-bow-384', $provider->embeddingModel());
        $this->assertSame(384, $provider->embeddingDimensions());
        $this->assertSame('mock', $provider->chatModel());

        $vector = $provider->embed('Refund policy');
        $this->assertCount(384, $vector);

        $structured = $provider->generateStructured(
            'System.',
            "Question: refund?\n\nContext:\n[1] Refund policy (chunk #0, score 0.90)\n\nRefunds take 5 days.",
            [
                'type' => 'object',
                'properties' => [
                    'answer' => ['type' => 'string'],
                    'confidence' => ['type' => 'number'],
                    'sources' => ['type' => 'array'],
                ],
            ],
        );

        // The 'answer' property gets the mock's extractive quote;
        // every other property gets its explicit empty default.
        $this->assertStringContainsString('Refunds take 5 days.', $structured['answer']);
        $this->assertSame(0, $structured['confidence']);
        $this->assertSame([], $structured['sources']);
    }

    public function test_existing_interfaces_delegate_to_unified_provider(): void
    {
        $embeddings = app(EmbeddingProvider::class);
        $chat = app(ChatClient::class);

        $this->assertCount(384, $embeddings->embed('Refund policy'));
        $this->assertSame('mock-bow-384', $embeddings->model());
        $this->assertSame(384, $embeddings->dimensions());

        // A prompt with no context block → the mock don't-know.
        $this->assertSame(RagService::DONT_KNOW, $chat->complete('System.', 'Question: hi'));

        $this->assertInstanceOf(MockAiProvider::class, app(AiProvider::class));
    }

    // -- Streaming (Day 20) ---------------------------------------

    public function test_mock_chat_stream_concatenates_to_chat_output(): void
    {
        $provider = new MockAiProvider;

        $userPrompt = "Question: refund?\n\nContext:\n[1] Refund policy (chunk #0, score 0.90)\n\nRefunds take 5 days.";

        $chunks = iterator_to_array($provider->chatStream('System.', $userPrompt));

        $this->assertNotEmpty($chunks);
        $this->assertSame($provider->chat('System.', $userPrompt), implode('', $chunks));
    }

    public function test_mock_chat_client_stream_concatenates_to_complete_output(): void
    {
        $client = app(ChatClient::class);

        $userPrompt = "Question: refund?\n\nContext:\n[1] Refund policy (chunk #0, score 0.90)\n\nRefunds take 5 days.";

        $chunks = iterator_to_array($client->completeStream('System.', $userPrompt));

        $this->assertSame($client->complete('System.', $userPrompt), implode('', $chunks));
    }

    public function test_ollama_chat_stream_parses_ndjson_lines(): void
    {
        Http::fake([
            'http://127.0.0.1:11434/api/chat' => Http::response(
                "{\"model\":\"llama3.1\",\"message\":{\"role\":\"assistant\",\"content\":\"Hello \"},\"done\":false}\n".
                "{\"model\":\"llama3.1\",\"message\":{\"role\":\"assistant\",\"content\":\"there\"},\"done\":false}\n".
                "{\"model\":\"llama3.1\",\"done\":true}\n",
                200,
            ),
        ]);

        $provider = new OllamaAiProvider('http://127.0.0.1:11434');

        $chunks = iterator_to_array($provider->chatStream('Be helpful.', 'Hi'));

        $this->assertSame(['Hello ', 'there'], $chunks);

        Http::assertSent(function ($request) {
            return $request->url() === 'http://127.0.0.1:11434/api/chat'
                && $request['model'] === 'llama3.1'
                && $request['stream'] === true
                && $request['messages'][0] === ['role' => 'system', 'content' => 'Be helpful.']
                && $request['messages'][1] === ['role' => 'user', 'content' => 'Hi'];
        });
    }

    public function test_ollama_chat_stream_malformed_line_throws(): void
    {
        Http::fake([
            'http://127.0.0.1:11434/api/chat' => Http::response(
                "{\"message\":{\"content\":\"Hello \"},\"done\":false}\nnot-json\n",
                200,
            ),
        ]);

        $provider = new OllamaAiProvider('http://127.0.0.1:11434');

        $chunks = [];

        try {
            foreach ($provider->chatStream('System.', 'Hi') as $chunk) {
                $chunks[] = $chunk;
            }

            $this->fail('Expected AiProviderException for the malformed line.');
        } catch (AiProviderException $e) {
            $this->assertStringContainsString('malformed JSON line', $e->getMessage());
        }

        // The good chunk arrived before the bad line.
        $this->assertSame(['Hello '], $chunks);
    }

    public function test_ollama_chat_stream_server_error_throws_before_any_chunk(): void
    {
        Http::fake([
            'http://127.0.0.1:11434/api/chat' => Http::response('model not found', 404),
        ]);

        $provider = new OllamaAiProvider('http://127.0.0.1:11434');

        $this->expectException(AiProviderException::class);
        $this->expectExceptionMessageMatches('/HTTP 404/');

        iterator_to_array($provider->chatStream('System.', 'Hi'));
    }

    public function test_ollama_chat_stream_with_no_content_throws(): void
    {
        Http::fake([
            'http://127.0.0.1:11434/api/chat' => Http::response(
                "{\"model\":\"llama3.1\",\"done\":true}\n",
                200,
            ),
        ]);

        $provider = new OllamaAiProvider('http://127.0.0.1:11434');

        $this->expectException(AiProviderException::class);
        $this->expectExceptionMessageMatches('/no message content/');

        iterator_to_array($provider->chatStream('System.', 'Hi'));
    }

    public function test_openai_chat_stream_parses_sse_data_lines(): void
    {
        Http::fake([
            'https://api.openai.com/v1/chat/completions' => Http::response(
                "data: {\"choices\":[{\"delta\":{\"role\":\"assistant\"}}]}\n\n".
                "data: {\"choices\":[{\"delta\":{\"content\":\"Hello \"}}]}\n\n".
                "data: {\"choices\":[{\"delta\":{\"content\":\"there\"}}]}\n\n".
                "data: [DONE]\n\n",
                200,
            ),
        ]);

        $provider = new OpenAiAiProvider('test-key');

        $chunks = iterator_to_array($provider->chatStream('Be helpful.', 'Hi'));

        // The role-only first chunk carries no content and is skipped.
        $this->assertSame(['Hello ', 'there'], $chunks);

        Http::assertSent(function ($request) {
            return $request->url() === 'https://api.openai.com/v1/chat/completions'
                && $request->hasHeader('Authorization', 'Bearer test-key')
                && $request['model'] === 'gpt-4o-mini'
                && $request['stream'] === true;
        });
    }

    public function test_openai_chat_stream_malformed_data_line_throws(): void
    {
        Http::fake([
            'https://api.openai.com/v1/chat/completions' => Http::response(
                "data: {\"choices\":[{\"delta\":{\"content\":\"Hello \"}}]}\n\ndata: not-json\n\n",
                200,
            ),
        ]);

        $provider = new OpenAiAiProvider('test-key');

        $chunks = [];

        try {
            foreach ($provider->chatStream('System.', 'Hi') as $chunk) {
                $chunks[] = $chunk;
            }

            $this->fail('Expected AiProviderException for the malformed data line.');
        } catch (AiProviderException $e) {
            $this->assertStringContainsString('malformed JSON line', $e->getMessage());
        }

        $this->assertSame(['Hello '], $chunks);
    }

    public function test_fallback_chat_stream_uses_fallback_when_primary_fails_before_first_chunk(): void
    {
        $fallback = new FallbackAiProvider(
            $this->failingProvider(),
            new MockAiProvider,
        );

        $chunks = iterator_to_array($fallback->chatStream('System.', 'Question: hi'));

        // The mock fallback has no context to quote, so it
        // answers with the fixed don't-know text.
        $this->assertSame(RagService::DONT_KNOW, implode('', $chunks));
    }

    public function test_fallback_chat_stream_surfaces_exception_when_both_fail(): void
    {
        $fallback = new FallbackAiProvider(
            $this->failingProvider('primary'),
            $this->failingProvider('secondary'),
        );

        $this->expectException(AiProviderException::class);
        $this->expectExceptionMessageMatches("/primary.*failed and fallback 'secondary' also failed during chatStream/");

        iterator_to_array($fallback->chatStream('System.', 'Hi'));
    }

    public function test_fallback_chat_stream_does_not_retry_after_a_chunk(): void
    {
        $primary = new class extends MockAiProvider
        {
            public function chatStream(string $systemPrompt, string $userPrompt): iterable
            {
                yield 'partial ';

                throw new AiProviderException('primary died mid-stream');
            }
        };

        $fallbackSpy = new class extends MockAiProvider
        {
            public bool $called = false;

            public function chatStream(string $systemPrompt, string $userPrompt): iterable
            {
                $this->called = true;

                yield 'fallback';
            }
        };

        $fallback = new FallbackAiProvider($primary, $fallbackSpy);

        $chunks = [];

        try {
            foreach ($fallback->chatStream('System.', 'Hi') as $chunk) {
                $chunks[] = $chunk;
            }

            $this->fail('Expected the primary mid-stream failure to propagate.');
        } catch (AiProviderException $e) {
            $this->assertSame('primary died mid-stream', $e->getMessage());
        }

        // The partial chunk went out; the fallback was never
        // tried — retrying would re-stream from the start and
        // duplicate the visible text.
        $this->assertSame(['partial '], $chunks);
        $this->assertFalse($fallbackSpy->called);
    }

    // -- Usage (Day 21) -------------------------------------------

    public function test_openai_chat_records_reported_usage(): void
    {
        Http::fake([
            'https://api.openai.com/v1/chat/completions' => Http::response([
                'choices' => [['message' => ['role' => 'assistant', 'content' => 'Hello']]],
                'usage' => ['prompt_tokens' => 12, 'completion_tokens' => 7, 'total_tokens' => 19],
            ], 200),
        ]);

        $provider = new OpenAiAiProvider('test-key');

        $this->assertNull($provider->lastUsage());

        $provider->chat('Be helpful.', 'Hi');

        $usage = $provider->lastUsage();
        $this->assertNotNull($usage);
        $this->assertSame(12, $usage->inputTokens);
        $this->assertSame(7, $usage->outputTokens);
        $this->assertSame(19, $usage->totalTokens());
        // The chat slot is untouched by embed calls and vice versa.
        $this->assertNull($provider->lastEmbeddingUsage());
    }

    public function test_openai_chat_without_usage_reports_null(): void
    {
        Http::fake([
            'https://api.openai.com/v1/chat/completions' => Http::response([
                'choices' => [['message' => ['role' => 'assistant', 'content' => 'Hello']]],
            ], 200),
        ]);

        $provider = new OpenAiAiProvider('test-key');

        $provider->chat('Be helpful.', 'Hi');

        $this->assertNull($provider->lastUsage());
    }

    public function test_openai_embed_records_reported_usage(): void
    {
        Http::fake([
            'https://api.openai.com/v1/embeddings' => Http::response([
                'data' => [['embedding' => $this->vector(1536), 'index' => 0]],
                'usage' => ['prompt_tokens' => 9, 'total_tokens' => 9],
            ], 200),
        ]);

        $provider = new OpenAiAiProvider('test-key');

        $provider->embed('Refund policy');

        $usage = $provider->lastEmbeddingUsage();
        $this->assertNotNull($usage);
        $this->assertSame(9, $usage->inputTokens);
        $this->assertSame(0, $usage->outputTokens);
        // Embeddings never touch the chat slot.
        $this->assertNull($provider->lastUsage());
    }

    public function test_openai_chat_stream_records_usage_chunk(): void
    {
        Http::fake([
            'https://api.openai.com/v1/chat/completions' => Http::response(
                "data: {\"choices\":[{\"delta\":{\"content\":\"Hello \"}}]}\n\n".
                "data: {\"choices\":[{\"delta\":{\"content\":\"there\"}}]}\n\n".
                "data: {\"choices\":[],\"usage\":{\"prompt_tokens\":10,\"completion_tokens\":5,\"total_tokens\":15}}\n\n".
                "data: [DONE]\n\n",
                200,
            ),
        ]);

        $provider = new OpenAiAiProvider('test-key');

        $chunks = iterator_to_array($provider->chatStream('Be helpful.', 'Hi'));

        $this->assertSame(['Hello ', 'there'], $chunks);

        $usage = $provider->lastUsage();
        $this->assertNotNull($usage);
        $this->assertSame(10, $usage->inputTokens);
        $this->assertSame(5, $usage->outputTokens);

        // The usage chunk only arrives when stream_options asks
        // for it — the request must carry include_usage.
        Http::assertSent(function ($request) {
            return $request['stream'] === true
                && $request['stream_options'] === ['include_usage' => true];
        });
    }

    public function test_ollama_chat_records_eval_counts(): void
    {
        Http::fake([
            'http://127.0.0.1:11434/api/chat' => Http::response([
                'model' => 'llama3.1',
                'message' => ['role' => 'assistant', 'content' => 'Hello'],
                'done' => true,
                'prompt_eval_count' => 20,
                'eval_count' => 8,
            ], 200),
        ]);

        $provider = new OllamaAiProvider('http://127.0.0.1:11434');

        $provider->chat('Be helpful.', 'Hi');

        $usage = $provider->lastUsage();
        $this->assertNotNull($usage);
        $this->assertSame(20, $usage->inputTokens);
        $this->assertSame(8, $usage->outputTokens);
    }

    public function test_ollama_chat_stream_records_eval_counts_from_done_line(): void
    {
        Http::fake([
            'http://127.0.0.1:11434/api/chat' => Http::response(
                "{\"model\":\"llama3.1\",\"message\":{\"role\":\"assistant\",\"content\":\"Hello \"},\"done\":false}\n".
                "{\"model\":\"llama3.1\",\"done\":true,\"prompt_eval_count\":20,\"eval_count\":8}\n",
                200,
            ),
        ]);

        $provider = new OllamaAiProvider('http://127.0.0.1:11434');

        $chunks = iterator_to_array($provider->chatStream('Be helpful.', 'Hi'));

        $this->assertSame(['Hello '], $chunks);

        $usage = $provider->lastUsage();
        $this->assertNotNull($usage);
        $this->assertSame(20, $usage->inputTokens);
        $this->assertSame(8, $usage->outputTokens);
    }

    public function test_ollama_embed_reports_usage_only_when_the_server_sends_it(): void
    {
        Http::fake([
            'http://127.0.0.1:11434/api/embed' => Http::response([
                'embeddings' => [$this->vector(768)],
            ], 200),
        ]);

        $provider = new OllamaAiProvider('http://127.0.0.1:11434');

        $provider->embed('Refund policy');

        // Older Ollama /api/embed responses carry no counts.
        $this->assertNull($provider->lastEmbeddingUsage());
    }

    public function test_mock_reports_no_usage(): void
    {
        $provider = new MockAiProvider;

        $provider->chat('System.', 'Question: hi');
        $this->assertNull($provider->lastUsage());

        $provider->embed('Refund policy');
        $this->assertNull($provider->lastEmbeddingUsage());
    }

    public function test_fallback_last_usage_comes_from_the_provider_that_ran(): void
    {
        Http::fake([
            'https://api.openai.com/v1/chat/completions' => Http::response([
                'choices' => [['message' => ['role' => 'assistant', 'content' => 'Hello']]],
                'usage' => ['prompt_tokens' => 12, 'completion_tokens' => 7, 'total_tokens' => 19],
            ], 200),
            'https://api.openai.com/v1/embeddings' => Http::response([
                'data' => [['embedding' => $this->vector(1536), 'index' => 0]],
                'usage' => ['prompt_tokens' => 9, 'total_tokens' => 9],
            ], 200),
        ]);

        // Primary ran: its counts are reported.
        $primaryRan = new FallbackAiProvider(
            new OpenAiAiProvider('test-key'),
            $this->failingProvider(),
        );
        $primaryRan->chat('System.', 'Hi');
        $this->assertSame(12, $primaryRan->lastUsage()->inputTokens);

        // Primary failed, fallback ran: the fallback's counts.
        $fallbackRan = new FallbackAiProvider(
            $this->failingProvider(),
            new OpenAiAiProvider('test-key'),
        );
        $fallbackRan->chat('System.', 'Hi');
        $this->assertSame(7, $fallbackRan->lastUsage()->outputTokens);

        $fallbackRan->embed('Refund policy');
        $this->assertSame(9, $fallbackRan->lastEmbeddingUsage()->inputTokens);
        // The embed did not overwrite the chat slot.
        $this->assertSame(7, $fallbackRan->lastUsage()->outputTokens);
    }

    public function test_adapters_expose_the_underlying_providers_usage(): void
    {
        Http::fake([
            'https://api.openai.com/v1/chat/completions' => Http::response([
                'choices' => [['message' => ['role' => 'assistant', 'content' => 'Hello']]],
                'usage' => ['prompt_tokens' => 12, 'completion_tokens' => 7, 'total_tokens' => 19],
            ], 200),
            'https://api.openai.com/v1/embeddings' => Http::response([
                'data' => [['embedding' => $this->vector(1536), 'index' => 0]],
                'usage' => ['prompt_tokens' => 9, 'total_tokens' => 9],
            ], 200),
        ]);

        $chat = new AiProviderChatAdapter(new OpenAiAiProvider('test-key'));
        $chat->complete('System.', 'Hi');
        $this->assertSame(12, $chat->lastUsage()->inputTokens);

        $embeddings = new AiProviderEmbeddingAdapter(new OpenAiAiProvider('test-key'));
        $embeddings->embed('Refund policy');
        $this->assertSame(9, $embeddings->lastUsage()->inputTokens);
    }

    // -- Helpers --------------------------------------------------

    /** A flat vector of $dimensions floats, all $value. */
    protected function vector(int $dimensions, float $value = 0.01): array
    {
        return array_fill(0, $dimensions, $value);
    }

    /** An AiProvider that fails every call with AiProviderException. */
    protected function failingProvider(string $name = 'broken'): AiProvider
    {
        return new class($name) implements AiProvider
        {
            public function __construct(protected string $providerName) {}

            public function name(): string
            {
                return $this->providerName;
            }

            public function chat(string $systemPrompt, string $userPrompt): string
            {
                throw new AiProviderException("Provider '{$this->providerName}' failed.");
            }

            public function chatStream(string $systemPrompt, string $userPrompt): iterable
            {
                throw new AiProviderException("Provider '{$this->providerName}' failed.");
            }

            public function generateStructured(string $systemPrompt, string $userPrompt, array $schema): array
            {
                throw new AiProviderException("Provider '{$this->providerName}' failed.");
            }

            public function embed(string $text): array
            {
                throw new AiProviderException("Provider '{$this->providerName}' failed.");
            }

            public function embedMany(array $texts): array
            {
                throw new AiProviderException("Provider '{$this->providerName}' failed.");
            }

            public function embeddingModel(): string
            {
                return 'broken';
            }

            public function embeddingDimensions(): int
            {
                return 0;
            }

            public function chatModel(): string
            {
                return 'broken';
            }

            public function lastUsage(): ?TokenUsage
            {
                return null;
            }

            public function lastEmbeddingUsage(): ?TokenUsage
            {
                return null;
            }
        };
    }
}
