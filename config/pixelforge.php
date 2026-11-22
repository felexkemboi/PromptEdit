<?php

return [
    'base_url' => env('PIXELFORGE_BASE_URL', 'https://api.pixelforge.example'),
    'api_key' => env('PIXELFORGE_API_KEY'),
    'webhook_secret' => env('PIXELFORGE_WEBHOOK_SECRET'),

    // Markup we charge users on top of Pixelforge's cost
    'markup_percent' => 25,

    // Per-1k-token rates — fill in from the docs
    'rates' => [
        'input_per_1k' => env('PIXELFORGE_INPUT_RATE', '0.001'),
        'output_per_1k' => env('PIXELFORGE_OUTPUT_RATE', '0.004'),
    ],

    // Optional multipliers per size/quality — fill in from docs if applicable
    'multipliers' => [
        'size' => [
            '256x256' => 1.0,
            '512x512' => 1.5,
            '1024x1024' => 2.5,
        ],
        'quality' => [
            'standard' => 1.0,
            'hd' => 1.5,
        ],
    ],

    // Expected output tokens for the *estimate* (real value unknown until completion)
    'expected_output_tokens' => [
        '256x256' => ['standard' => 200, 'hd' => 400],
        '512x512' => ['standard' => 400, 'hd' => 800],
        '1024x1024' => ['standard' => 800, 'hd' => 1600],
    ],
];
