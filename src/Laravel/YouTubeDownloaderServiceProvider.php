<?php

declare(strict_types=1);

namespace Suprsonic\YouTube\Laravel;

use Illuminate\Support\ServiceProvider;
use Suprsonic\YouTube\YouTubeDownloader;

/** Gives Laravel a YouTubeDownloader with the key of config/services.php (`suprsonic.key`), or of SUPRSONIC_API_KEY. */
class YouTubeDownloaderServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(YouTubeDownloader::class, fn ($app) => new YouTubeDownloader($app['config']->get('services.suprsonic.key')));
    }
}
