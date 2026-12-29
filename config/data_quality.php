<?php

use App\Models\Category;
use App\Models\Post;
use App\Models\Setting;
use App\Models\Tag;
use App\Models\User;

/*
| Incomplete-data checks. App\Observers\IncompleteDataObserver alerts the admins
| when one of these records is saved with a missing value; the same rules are
| run on demand by `php artisan data:check` and <livewire:admin.data-check />.
*/

return [

    /* Turns the automatic alerts off; on-demand checks keep working. */
    'alerts' => env('DATA_QUALITY_ALERTS', true),

    /* Locales a translatable field must be filled in; null = all available locales. */
    'locales' => null,

    /* Records listed per model in a report; the rest are only counted. */
    'max_listed' => 50,

    /*
    | Per model:
    |   - fields:          must be filled; watched by the observer
    |   - on_demand:       extra fields checked on demand only, because they are
    |                      normally empty when the record is first saved
    |   - title_attribute: names the record in reports
    |   - permission:      needed to run the check from the admin UI
    |   - routes:          where the alert links to (one record / several)
    */
    'models' => [

        'post' => [
            'model' => Post::class,
            'fields' => ['title', 'excerpt', 'body', 'category_id'],
            'title_attribute' => 'title',
            'permission' => 'manage posts',
            'routes' => ['edit' => 'admin.posts.edit', 'index' => 'admin.posts.index'],
        ],

        'category' => [
            'model' => Category::class,
            'fields' => ['name', 'description'],
            'title_attribute' => 'name',
            'permission' => 'manage categories',
            'routes' => ['edit' => 'admin.categories.edit', 'index' => 'admin.categories.index'],
        ],

        'tag' => [
            'model' => Tag::class,
            'fields' => ['name'],
            'title_attribute' => 'name',
            'permission' => 'manage tags',
            'routes' => ['index' => 'admin.tags.index'],
        ],

        'user' => [
            'model' => User::class,
            'fields' => ['name', 'email'],
            'on_demand' => ['email_verified_at'],
            'title_attribute' => 'name',
            'permission' => 'manage users',
            'routes' => ['edit' => 'admin.users.edit', 'index' => 'admin.users.index'],
        ],

        'setting' => [
            'model' => Setting::class,
            'fields' => ['site_name', 'site_description', 'support_email'],
            'title_attribute' => 'site_name',
            'permission' => 'manage settings',
            'routes' => ['edit' => 'admin.settings', 'index' => 'admin.settings'],
        ],

    ],

];
