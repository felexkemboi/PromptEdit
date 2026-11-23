<?php

return [
    'base_url'       => env('PIXELFORGE_BASE_URL', 'https://pixelforge.promptedit.dev'),
    'api_key'        => env('PIXELFORGE_API_KEY'),
    'webhook_secret' => env('PIXELFORGE_WEBHOOK_SECRET'),

    'markup_percent' => 25,

    // Rates in USD per million tokens, from the API docs Pricing section.
    // Also returned by Pixelforge on every generation response — we trust
    // the API's value for actual billing, and use these for the pre-submit
    // estimate. Keep in sync manually if the API ever changes them.
    'rates' => [
        'input_text_tokens'  => env('PIXELFORGE_RATE_INPUT_TEXT',  '5.00'),
        'input_image_tokens' => env('PIXELFORGE_RATE_INPUT_IMAGE', '10.00'),
        'output_tokens'      => env('PIXELFORGE_RATE_OUTPUT',      '40.00'),
        'reasoning_tokens'   => env('PIXELFORGE_RATE_REASONING',   '12.50'),
    ],

    'sizes'     => ['1024x1024', '1536x1024', '1024x1536'],
    'qualities' => ['low', 'medium', 'high'],

    // Heuristic expected output tokens for the ESTIMATE only. The one
    // completed sample (1024x1024, high) had 4300 output + 1385 reasoning.
    // Scale linearly for lower quality. Real value is read from usage on
    // completion, so estimates may be off by up to 2x — that's disclosed
    // in the UI.
    'expected_output_tokens' => [
        'low'    => 1100,
        'medium' => 2200,
        'high'   => 4300,
    ],
    'expected_reasoning_ratio' => 0.322,
];
