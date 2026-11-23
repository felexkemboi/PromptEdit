<?php

namespace Tests\Feature;

use App\Models\Generation;
use App\Models\User;
use App\Models\WebhookEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class WebhookTest extends TestCase
{
    use RefreshDatabase;

    private string $secret = 'test_webhook_secret';

    protected function setUp(): void
    {
        parent::setUp();
        config(['pixelforge.webhook_secret' => $this->secret]);
    }

    private function postSigned(array $payload): TestResponse
    {
        $body = json_encode($payload);
        $timestamp = time();
        $signature = hash_hmac('sha256', $timestamp . '.' . $body, $this->secret);

        return $this->call(
            'POST',
            '/webhooks/pixelforge',
            [], [], [],
            [
                'HTTP_X_PIXELFORGE_SIGNATURE' => "t={$timestamp},v1={$signature}",
                'CONTENT_TYPE' => 'application/json',
            ],
            $body
        );
    }

    private function makeGeneration(array $overrides = []): Generation
    {
        $user = User::factory()->create();
        return Generation::create(array_merge([
            'user_id' => $user->id,
            'prompt' => 'test',
            'size' => '1024x1024',
            'quality' => 'high',
            'status' => 'processing',
            'provider_request_id' => 'gen_test_123',
            'estimated_cost_micros' => 200_000,
        ], $overrides));
    }

    private function succeededPayload(string $providerId = 'gen_test_123', ?string $eventId = null): array
    {
        return [
            'id' => $eventId ?? 'evt_' . uniqid(),
            'type' => 'generation.succeeded',
            'data' => [
                'id' => $providerId,
                'status' => 'succeeded',
                'usage' => [
                    'input_text_tokens' => 3,
                    'input_image_tokens' => 0,
                    'output_tokens' => 4300,
                    'reasoning_tokens' => 1385,
                ],
                'rates' => [
                    'input_text_tokens' => '5.00',
                    'input_image_tokens' => '10.00',
                    'output_tokens' => '40.00',
                    'reasoning_tokens' => '12.50',
                ],
                'image_url' => 'https://img.test/1.png',
                'error' => null,
            ],
        ];
    }

    private function failedPayload(string $providerId = 'gen_test_123', ?string $eventId = null): array
    {
        return [
            'id' => $eventId ?? 'evt_' . uniqid(),
            'type' => 'generation.failed',
            'data' => [
                'id' => $providerId,
                'status' => 'failed',
                'error' => 'Prompt rejected by safety filter',
            ],
        ];
    }

    private function processingPayload(string $providerId = 'gen_test_123', ?string $eventId = null): array
    {
        return [
            'id' => $eventId ?? 'evt_' . uniqid(),
            'type' => 'generation.processing',
            'data' => [
                'id' => $providerId,
                'status' => 'processing',
            ],
        ];
    }

    public function test_valid_success_webhook_records_cost(): void
    {
        $gen = $this->makeGeneration();

        $response = $this->postSigned($this->succeededPayload());

        $response->assertStatus(200);
        $gen->refresh();
        $this->assertSame('succeeded', $gen->status);
        $this->assertSame(189_328, $gen->provider_cost_micros);
        $this->assertSame(236_660, $gen->actual_cost_micros);
        $this->assertSame('https://img.test/1.png', $gen->output_image_url);
        $this->assertSame(1, WebhookEvent::count());
    }

    public function test_duplicate_event_id_is_rejected_without_double_charge(): void
    {
        $gen = $this->makeGeneration();
        $payload = $this->succeededPayload();
        $eventId = $payload['id'];

        $first = $this->postSigned($payload);
        $second = $this->postSigned(['id' => $eventId] + $payload);

        $first->assertStatus(200);
        $second->assertStatus(200);
        $this->assertSame('duplicate', $second->getContent());

        $gen->refresh();
        $this->assertSame(236_660, $gen->actual_cost_micros);
        $this->assertSame(1, WebhookEvent::count());
    }

    public function test_different_event_ids_same_generation_does_not_double_charge(): void
    {
        $gen = $this->makeGeneration();

        $first = $this->postSigned($this->succeededPayload(eventId: 'evt_a'));
        $second = $this->postSigned($this->succeededPayload(eventId: 'evt_b'));

        $first->assertStatus(200);
        $second->assertStatus(200);

        $gen->refresh();
        $this->assertSame(236_660, $gen->actual_cost_micros);
        $this->assertSame(2, WebhookEvent::count());
    }

    public function test_out_of_order_processing_after_succeeded_does_not_regress(): void
    {
        $gen = $this->makeGeneration();

        $this->postSigned($this->succeededPayload());
        $this->postSigned($this->processingPayload());

        $gen->refresh();
        $this->assertSame('succeeded', $gen->status);
        $this->assertSame(236_660, $gen->actual_cost_micros);
    }

    public function test_out_of_order_failed_after_succeeded_does_not_regress(): void
    {
        $gen = $this->makeGeneration();

        $this->postSigned($this->succeededPayload());
        $this->postSigned($this->failedPayload());

        $gen->refresh();
        $this->assertSame('succeeded', $gen->status);
        $this->assertSame(236_660, $gen->actual_cost_micros);
    }

    public function test_failed_generation_costs_nothing(): void
    {
        $gen = $this->makeGeneration();

        $this->postSigned($this->failedPayload());

        $gen->refresh();
        $this->assertSame('failed', $gen->status);
        $this->assertSame(0, $gen->actual_cost_micros);
        $this->assertSame(0, $gen->provider_cost_micros);
        $this->assertNotNull($gen->error_message);
    }

    public function test_succeeded_after_failed_does_not_revive(): void
    {
        $gen = $this->makeGeneration();

        $this->postSigned($this->failedPayload());
        $this->postSigned($this->succeededPayload());

        $gen->refresh();
        $this->assertSame('failed', $gen->status);
        $this->assertSame(0, $gen->actual_cost_micros);
    }

    public function test_invalid_signature_returns_401_and_writes_nothing(): void
    {
        $gen = $this->makeGeneration();

        $payload = $this->succeededPayload();
        $body = json_encode($payload);

        $response = $this->call(
            'POST',
            '/webhooks/pixelforge',
            [], [], [],
            [
                'HTTP_X_PIXELFORGE_SIGNATURE' => 't=' . time() . ',v1=deadbeef',
                'CONTENT_TYPE' => 'application/json',
            ],
            $body
        );

        $response->assertStatus(401);
        $gen->refresh();
        $this->assertSame('processing', $gen->status);
        $this->assertNull($gen->actual_cost_micros);
        $this->assertSame(0, WebhookEvent::count());
    }

    public function test_expired_signature_returns_401(): void
    {
        $payload = $this->succeededPayload();
        $body = json_encode($payload);
        $timestamp = time() - 400;
        $signature = hash_hmac('sha256', $timestamp . '.' . $body, $this->secret);

        $response = $this->call(
            'POST',
            '/webhooks/pixelforge',
            [], [], [],
            [
                'HTTP_X_PIXELFORGE_SIGNATURE' => "t={$timestamp},v1={$signature}",
                'CONTENT_TYPE' => 'application/json',
            ],
            $body
        );

        $response->assertStatus(401);
    }

    public function test_unknown_generation_id_returns_200(): void
    {
        $response = $this->postSigned($this->succeededPayload('gen_does_not_exist'));

        $response->assertStatus(200);
    }
}
