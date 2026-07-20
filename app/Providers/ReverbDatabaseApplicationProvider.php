<?php

namespace App\Providers;

use App\Services\NgoTools;
use Illuminate\Support\Collection;
use Laravel\Reverb\Application;
use Laravel\Reverb\Contracts\ApplicationProvider;
use Laravel\Reverb\Exceptions\InvalidApplication;

class ReverbDatabaseApplicationProvider implements ApplicationProvider
{
    public function all(): Collection
    {
        return cache()->get('allApps', collect());
    }

    public function findById(string $id): Application
    {
        return $this->cacheApp('app_id', $id);
    }

    public function findByKey(string $key): Application
    {
        return $this->cacheApp('key', $key);
    }

    private function cacheApp(string $field, string $value): Application
    {
        return cache()->rememberForever("app-{$field}-{$value}", function () use ($field, $value) {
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

            $items = cache()->get('allApps', collect());
            cache()->put('allApps', $items->push($application)->unique());

            return $application;
        });
    }
}
