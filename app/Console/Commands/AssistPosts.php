<?php

namespace App\Console\Commands;

use App\Jobs\AssistPostJob;
use App\Models\Post;
use Illuminate\Console\Command;

/** Queues AssistPostJob for posts that are missing an excerpt (or a translation). */
class AssistPosts extends Command
{
    protected $signature = 'posts:assist
        {--translate : Also seed missing locales with a machine translation (needs ANTHROPIC_API_KEY)}
        {--source= : Locale to translate from (defaults to the fallback locale)}';

    protected $description = 'Queue AI/trim-based excerpt and seed-translation assists for posts';

    public function handle(): int
    {
        $count = 0;

        Post::query()->orderBy('id')->each(function (Post $post) use (&$count): void {
            AssistPostJob::dispatch($post->id, (bool) $this->option('translate'), $this->option('source') ?: null);
            $count++;
        });

        $this->info("Queued {$count} post(s).");

        return self::SUCCESS;
    }
}
