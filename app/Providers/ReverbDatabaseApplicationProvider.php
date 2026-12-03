<?php

namespace App\Providers;

use App\Services\NgoTools;
use Illuminate\Support\Collection;
use Laravel\Reverb\Application;
use Laravel\Reverb\Contracts\ApplicationProvider;
use Laravel\Reverb\Exceptions\InvalidApplication;

class ReverbDatabaseApplicationProvider implements ApplicationProvider
{
    public const ALL_APPS_CACHE_KEY = 'allApps';

    /**
     * @return Collection<int, Application>
     */
    public function all(): Collection
    {
        return collect(cache()->get(self::ALL_APPS_CACHE_KEY, []))->values();
    }

    public function findById(string $id): Application
    {
        return $this->cacheApp('app_id', $id);
    }

    public function findByKey(string $key): Application
    {
        return $this->cacheApp('key', $key);
    }

    /**
     * Apps are cached for a limited time only: NGO.Tools may change an app's allowed origins
     * (a tenant's domain changes when its slug changes, website domains come and go), and a
     * forever cache would keep rejecting the new origin. The key prefix differs from the one the
     * former forever cache used, so its entries are ignored instead of living on.
     */
    private function cacheApp(string $field, string $value): Application
    {
        return cache()->remember("websocket-app-{$field}-{$value}", $this->ttl(), function () use ($field, $value) {
            $app = collect(NgoTools::make()->getWebsocketApps())
                ->firstWhere($field, $value)
                ?? collect(config('reverb.apps.apps'))->firstWhere($field, $value);

            if ($app === null) {
                throw new InvalidApplication;
            }

            $application = new Application(
                id: $app['app_id'],
                key: $app['key'],
                secret: $app['secret'],
                pingInterval: $app['ping_interval'],
                activityTimeout: $app['activity_timeout'],
                allowedOrigins: $app['allowed_origins'],
                maxMessageSize: $app['max_message_size'],
                options: $app['options'],
            );

            $this->rememberInAllApps($application);

            return $application;
        });
    }

    /**
     * Keyed by app id, so a refreshed app replaces its stale copy instead of piling up next to it.
     */
    private function rememberInAllApps(Application $application): void
    {
        $apps = collect(cache()->get(self::ALL_APPS_CACHE_KEY, []))
            ->keyBy(fn (Application $cached) => $cached->id());

        $apps->put($application->id(), $application);

        cache()->put(self::ALL_APPS_CACHE_KEY, $apps->all(), $this->ttl());
    }

    private function ttl(): int
    {
        return max(1, (int) config('ngo.websocket-apps-cache-ttl', 300));
    }
}
