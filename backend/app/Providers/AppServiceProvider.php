<?php

namespace App\Providers;

use App\Models\Account\User;
use App\Models\Admin\Admin;
use App\Models\Commerce\Product;
use App\Models\Commerce\ProductVersion;
use App\Models\Creator\CreatorProfile;
use App\Models\Messaging\Message;
use App\Models\Social\Comment;
use App\Models\Social\Post;
use App\Models\Tracking\Entry;
use App\Models\Tracking\Tracker;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Relation::morphMap([
            'user' => User::class,
            'tracker' => Tracker::class,
            'entry' => Entry::class,
            'post' => Post::class,
            'comment' => Comment::class,
            'message' => Message::class,
            'creator_profile' => CreatorProfile::class,
            'product' => Product::class,
            'product_version' => ProductVersion::class,
            'admin' => Admin::class,
        ]);
    }
}
