<?php

namespace Tests\Feature;

use App\Jobs\AssistPostJob;
use App\Models\Category;
use App\Models\Post;
use App\Models\User;
use App\Services\AiAssistService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class AiAssistTest extends TestCase
{
    use RefreshDatabase;

    private function post(array $attrs = []): Post
    {
        return Post::query()->create(array_merge([
            'title' => ['en' => 'Hello'],
            'body' => ['en' => '<p>'.str_repeat('Word ', 80).'</p>'],
            'category_id' => Category::factory()->create()->id,
            'user_id' => User::factory()->create()->id,
        ], $attrs));
    }

    public function test_excerpt_falls_back_to_a_trim_without_an_api_key(): void
    {
        config(['services.anthropic.key' => null]);
        Http::fake();

        $excerpt = app(AiAssistService::class)->excerpt('<p>'.str_repeat('Word ', 80).'</p>', 'en');

        $this->assertNotNull($excerpt);
        $this->assertLessThanOrEqual(AiAssistService::EXCERPT_LENGTH + 1, mb_strlen($excerpt));
        Http::assertNothingSent();
    }

    public function test_job_fills_an_empty_excerpt_but_never_overwrites_one(): void
    {
        config(['services.anthropic.key' => null]);

        $empty = $this->post();
        $filled = $this->post(['title' => ['en' => 'Other'], 'excerpt' => ['en' => 'Keep me']]);

        (new AssistPostJob($empty->id))->handle(app(AiAssistService::class));
        (new AssistPostJob($filled->id))->handle(app(AiAssistService::class));

        $this->assertNotEmpty($empty->fresh()->getTranslation('excerpt', 'en', false));
        $this->assertSame('Keep me', $filled->fresh()->getTranslation('excerpt', 'en', false));
    }

    public function test_job_seeds_missing_locales_with_a_translation(): void
    {
        config(['services.anthropic.key' => 'test-key']);
        Http::fake(['*' => Http::response(['content' => [['text' => json_encode([
            'title' => 'Bonjour', 'excerpt' => 'Court', 'body' => 'Corps',
        ])]]])]);

        $post = $this->post(['excerpt' => ['en' => 'Short']]);

        (new AssistPostJob($post->id, translate: true, sourceLocale: 'en'))->handle(app(AiAssistService::class));

        $this->assertSame('Bonjour', $post->fresh()->getTranslation('title', 'fr', false));
        $this->assertSame('Hello', $post->fresh()->getTranslation('title', 'en', false));
    }

    public function test_command_queues_one_job_per_post(): void
    {
        Queue::fake();
        $this->post();
        $this->post(['title' => ['en' => 'Second']]);

        $this->artisan('posts:assist')->assertSuccessful();

        Queue::assertPushed(AssistPostJob::class, 2);
    }
}
