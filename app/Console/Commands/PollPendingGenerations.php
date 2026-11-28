<?php

namespace App\Console\Commands;

use App\Jobs\PollGenerationJob;
use App\Models\Generation;
use Illuminate\Console\Command;

class PollPendingGenerations extends Command
{
    protected $signature = 'generations:poll-pending';

    protected $description = 'Re-queue polling for generations stuck in queued/processing';

    public function handle(): int
    {
        $count = Generation::query()
            ->whereIn('status', ['queued', 'processing'])
            ->where('created_at', '>', now()->subMinutes(30))
            ->whereNotNull('provider_request_id')
            ->get()
            ->each(fn (Generation $g) => PollGenerationJob::dispatch($g->id))
            ->count();

        $this->info("Re-queued {$count} pending generation(s)");

        return self::SUCCESS;
    }
}
