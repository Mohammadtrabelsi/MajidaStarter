<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\User;
use App\Notifications\IncompleteDataNotification;
use App\Services\CategoryService;
use App\Services\SpreadsheetService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

class IncompleteDataTest extends TestCase
{
    use RefreshDatabase;

    private const COMPLETE = ['en' => 'Travel', 'fr' => 'Voyages', 'ar' => 'سفر'];

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        config(['data_quality.alerts' => true]);
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->admin = User::factory()->admin()->create();
    }

    public function test_saving_an_incomplete_record_alerts_admins_once(): void
    {
        Notification::fake();
        $this->actingAs($this->admin);

        $category = Category::create(['name' => ['en' => 'Travel'], 'description' => self::COMPLETE]);
        $category->update(['is_active' => false]);

        Notification::assertSentToTimes($this->admin, IncompleteDataNotification::class, 1);
        Notification::assertSentTo($this->admin, IncompleteDataNotification::class,
            fn (IncompleteDataNotification $n) => $n->payload['model_id'] === $category->id
                && str_contains($n->payload['message'], 'name (')
                && $n->payload['action_url'] === route('admin.categories.edit', $category->id));
    }

    public function test_a_complete_record_does_not_alert(): void
    {
        Notification::fake();

        Category::create(['name' => self::COMPLETE, 'description' => self::COMPLETE]);

        Notification::assertNotSentTo($this->admin, IncompleteDataNotification::class);
    }

    public function test_a_rolled_back_save_does_not_alert(): void
    {
        Notification::fake();

        DB::beginTransaction();
        Category::create(['name' => ['en' => 'Gone']]);
        DB::rollBack();

        Notification::assertNotSentTo($this->admin, IncompleteDataNotification::class);
    }

    public function test_an_import_sends_one_summary_alert(): void
    {
        Notification::fake();
        $path = tempnam(sys_get_temp_dir(), 'imp').'.csv';
        file_put_contents($path, "name_en\nOne\nTwo\nThree\n");
        $categories = app(CategoryService::class);

        $result = app(SpreadsheetService::class)->import(
            $path, 'csv', $categories->importRules(), fn (array $row): bool => $categories->importRow($row),
        );

        unlink($path);
        $this->assertSame(3, $result->created);
        $this->assertSame(3, $result->incomplete[0]['total']);
        Notification::assertSentToTimes($this->admin, IncompleteDataNotification::class, 1);
    }

    public function test_the_command_finds_rows_written_without_model_events(): void
    {
        DB::table('categories')->insert(['name' => '{"en":"Raw"}', 'slug' => 'raw']);
        Notification::fake();

        $this->artisan('data:check', ['--model' => ['category'], '--notify' => true])
            ->expectsOutputToContain('category: 1 incomplete')
            ->assertExitCode(1);

        Notification::assertSentTo($this->admin, IncompleteDataNotification::class);
        $this->artisan('data:check', ['--model' => ['nope']])->assertExitCode(2);
    }

    public function test_the_admin_pages_include_the_check(): void
    {
        $this->actingAs($this->admin);

        foreach (['dashboard', 'users.index', 'posts.index', 'categories.index', 'categories.import', 'tags.index', 'settings'] as $page) {
            $this->get(route("admin.{$page}"))->assertOk()->assertSeeLivewire('admin.data-check');
        }
    }

    public function test_the_component_checks_on_demand_and_respects_permissions(): void
    {
        Category::factory()->create(['name' => ['en' => 'Half']]);

        Livewire::actingAs($this->admin)->test('admin.data-check', ['model' => 'category'])
            ->call('run')
            ->assertSee('Half');

        Livewire::actingAs(User::factory()->create())->test('admin.data-check', ['model' => 'category'])
            ->assertForbidden();
    }
}
