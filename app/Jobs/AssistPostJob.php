<?php

namespace App\Jobs;

use App\Models\Post;
use App\Services\AiAssistService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Fills the gaps in one post: an empty excerpt in any locale that has a body,
 * and (optionally) a seed translation of the title/excerpt/body for locales
 * that have none, translated from the post's source locale. Existing text is
 * never overwritten.
 */
class AssistPostJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public function __construct(
        public int $postId,
        public bool $translate = false,
        public ?string $sourceLocale = null,
    ) {}

    public function handle(AiAssistService $ai): void
    {
        $post = Post::query()->find($this->postId);

        if (! $post) {
            return;
        }

        $locales = array_keys((array) config('app.available_locales'));
        $source = $this->sourceLocale ?? (string) config('app.fallback_locale');

        foreach ($locales as $locale) {
            $body = (string) $post->getTranslation('body', $locale, false);

            if ($body !== '' && blank($post->getTranslation('excerpt', $locale, false))) {
                $excerpt = $ai->excerpt($body, $locale);

                if ($excerpt !== null) {
                    $post->setTranslation('excerpt', $locale, $excerpt);
                }
            }
        }

        if ($this->translate && $ai->enabled()) {
            $from = [
                'title' => (string) $post->getTranslation('title', $source, false),
                'excerpt' => (string) $post->getTranslation('excerpt', $source, false),
                'body' => (string) $post->getTranslation('body', $source, false),
            ];

            foreach (array_diff($locales, [$source]) as $locale) {
                if (filled($post->getTranslation('title', $locale, false)) || filled($post->getTranslation('body', $locale, false))) {
                    continue;
                }

                foreach ($ai->translate($from, $source, $locale) ?? [] as $field => $value) {
                    $post->setTranslation($field, $locale, $value);
                }
            }
        }

        if ($post->isDirty()) {
            $post->save();
        }
    }
}
