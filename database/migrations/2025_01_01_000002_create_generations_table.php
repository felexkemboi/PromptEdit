<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('generations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();

            // Input
            $t->text('prompt');
            $t->string('size');
            $t->string('quality');
            $t->json('reference_image_urls')->nullable();

            // Provider tracking
            $t->string('provider_request_id')->nullable()->unique();
            $t->string('status')->default('queued'); // queued|processing|succeeded|failed

            // Money — integer microdollars
            $t->unsignedBigInteger('estimated_cost_micros');
            $t->unsignedBigInteger('actual_cost_micros')->nullable();
            $t->unsignedBigInteger('provider_cost_micros')->nullable();

            // Usage
            $t->unsignedBigInteger('input_tokens')->nullable();
            $t->unsignedBigInteger('output_tokens')->nullable();

            // Output
            $t->text('output_image_url')->nullable();
            $t->text('error_message')->nullable();
            $t->timestamp('completed_at')->nullable();

            $t->timestamps();

            $t->index(['user_id', 'created_at']);
            $t->index('status');
        });

        Schema::create('webhook_events', function (Blueprint $t) {
            $t->id();
            $t->string('provider_event_id')->unique();
            $t->string('type');
            $t->json('payload');
            $t->timestamp('processed_at')->nullable();
            $t->timestamps();
        });

        Schema::create('credit_transactions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->bigInteger('amount_micros'); // signed
            $t->string('type'); // purchase|generation_charge|refund
            $t->string('reference_type')->nullable();
            $t->unsignedBigInteger('reference_id')->nullable();
            $t->timestamps();

            $t->index(['user_id', 'created_at']);
            $t->index(['reference_type', 'reference_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('credit_transactions');
        Schema::dropIfExists('webhook_events');
        Schema::dropIfExists('generations');
    }
};
