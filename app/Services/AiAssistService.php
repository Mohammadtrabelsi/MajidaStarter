<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Optional writing assists for posts: an excerpt from the body and a first-pass
 * translation to seed a missing locale. Both are drafts for an editor to
 * review. Without an API key the excerpt degrades to a plain trim and
 * translation is unavailable, so nothing breaks when AI is not configured.
 */
class AiAssistService
{
    public const EXCERPT_LENGTH = 160;

    public function enabled(): bool
    {
        return filled(config('services.anthropic.key'));
    }

    public function excerpt(string $body, string $locale): ?string
    {
        $text = trim(preg_replace('/\s+/u', ' ', strip_tags($body)) ?? '');

        if ($text === '') {
            return null;
        }

        if ($this->enabled()) {
            $summary = $this->complete(
                'Write a one or two sentence excerpt (max '.self::EXCERPT_LENGTH.' characters) of the following article, '
                ."in the language with ISO code '{$locale}'. Reply with the excerpt only.\n\n".Str::limit($text, 6000, ''),
            );

            if ($summary !== null) {
                return Str::limit($summary, self::EXCERPT_LENGTH, '…');
            }
        }

        return Str::limit($text, self::EXCERPT_LENGTH, '…', preserveWords: true);
    }

    /**
     * @param  array<string, string>  $fields  field => text in $from
     * @return array<string, string>|null translated fields, or null when AI is off or the call failed
     */
    public function translate(array $fields, string $from, string $to): ?array
    {
        $fields = array_filter($fields, fn ($value) => filled($value));

        if (! $this->enabled() || $fields === []) {
            return null;
        }

        $reply = $this->complete(
            "Translate the values of this JSON object from '{$from}' to '{$to}' (ISO language codes). "
            ."Keep the keys and any HTML/markdown formatting. Reply with the JSON object only.\n\n"
            .json_encode($fields, JSON_UNESCAPED_UNICODE),
        );

        $decoded = $reply !== null ? json_decode($reply, true) : null;

        if (! is_array($decoded)) {
            return null;
        }

        return array_intersect_key(array_map('strval', $decoded), $fields);
    }

    private function complete(string $prompt): ?string
    {
        $response = Http::withHeaders([
            'x-api-key' => (string) config('services.anthropic.key'),
            'anthropic-version' => '2023-06-01',
        ])->timeout(60)->post((string) config('services.anthropic.url'), [
            'model' => config('services.anthropic.model'),
            'max_tokens' => 4096,
            'messages' => [['role' => 'user', 'content' => $prompt]],
        ]);

        if ($response->failed()) {
            return null;
        }

        $text = trim((string) $response->json('content.0.text'));

        return $text !== '' ? $text : null;
    }
}
