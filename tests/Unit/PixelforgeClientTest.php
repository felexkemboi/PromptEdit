<?php

namespace Tests\Unit;

use App\Services\Pixelforge\PixelforgeClient;
use App\Services\Pixelforge\PixelforgeException;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PixelforgeClientTest extends TestCase
{
    public function test_create_generation_normalizes_id(): void
    {
        Http::fake([
            '*/v1/generations' => Http::response(['id' => 'gen_123', 'status' => 'queued']),
        ]);

        $client = new PixelforgeClient('https://fake.test', 'key');
        $result = $client->createGeneration(
            ['prompt' => 'x', 'size' => '1024x1024', 'quality' => 'high'],
            'idem-1'
        );

        $this->assertSame('gen_123', $result['id']);
        $this->assertSame('queued', $result['status']);
    }

    public function test_create_generation_throws_on_error(): void
    {
        Http::fake([
            '*/v1/generations' => Http::response(['error' => ['message' => 'nope']], 400),
        ]);

        $client = new PixelforgeClient('https://fake.test', 'key');

        $this->expectException(PixelforgeException::class);
        $client->createGeneration(
            ['prompt' => 'x', 'size' => '1024x1024', 'quality' => 'high'],
            'idem-2'
        );
    }

    public function test_get_generation_normalizes_top_level_image_url(): void
    {
        Http::fake([
            '*/v1/generations/gen_123' => Http::response([
                'id' => 'gen_123',
                'status' => 'succeeded',
                'usage' => [
                    'input_text_tokens' => 3,
                    'input_image_tokens' => 0,
                    'output_tokens' => 4300,
                    'reasoning_tokens' => 1385,
                    'total_tokens' => 5688,
                ],
                'rates' => [
                    'input_text_tokens' => '5.00',
                    'input_image_tokens' => '10.00',
                    'output_tokens' => '40.00',
                    'reasoning_tokens' => '12.50',
                ],
                'image_url' => 'https://img.test/1.png',
                'error' => null,
            ]),
        ]);

        $client = new PixelforgeClient('https://fake.test', 'key');
        $result = $client->getGeneration('gen_123');

        $this->assertSame('succeeded', $result['status']);
        $this->assertSame('https://img.test/1.png', $result['output']['image_url']);
        $this->assertSame(4300, $result['usage']['output_tokens']);
        $this->assertSame('40.00', $result['rates']['output_tokens']);
    }
}
