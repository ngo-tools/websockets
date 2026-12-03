<?php

use App\Providers\ReverbDatabaseApplicationProvider;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Laravel\Reverb\Application;
use Laravel\Reverb\Exceptions\InvalidApplication;

function registryApp(array $overrides = []): array
{
    return array_merge([
        'key' => 'app-key-1',
        'secret' => 'app-secret-1',
        'app_id' => 'app-id-1',
        'allowed_origins' => ['tenant.ngo.tools'],
        'options' => ['host' => 'ws.ngo.tools', 'port' => 443, 'scheme' => 'https', 'useTLS' => true],
        'ping_interval' => 60,
        'activity_timeout' => 30,
        'max_message_size' => 10000,
    ], $overrides);
}

function fakeRegistry(array $apps): void
{
    Http::fake(['*websocket-apps*' => Http::response($apps, 200)]);
}

beforeEach(function () {
    Cache::flush();
    config([
        'services.ngo-tools.endpoint' => 'https://api.test/api',
        'services.ngo-tools.websocket-apps-key' => 'test-token',
        // No env app by default; test #7 opts one in explicitly.
        'reverb.apps.apps' => [],
    ]);
});

it('throws InvalidApplication for an unknown app id', function () {
    fakeRegistry([registryApp()]);

    expect(fn () => (new ReverbDatabaseApplicationProvider)->findById('does-not-exist'))
        ->toThrow(InvalidApplication::class);
});

it('throws InvalidApplication for an unknown key', function () {
    fakeRegistry([registryApp()]);

    expect(fn () => (new ReverbDatabaseApplicationProvider)->findByKey('does-not-exist'))
        ->toThrow(InvalidApplication::class);
});

it('maps a known app id to a fully populated Application', function () {
    fakeRegistry([registryApp()]);

    $app = (new ReverbDatabaseApplicationProvider)->findById('app-id-1');

    expect($app)->toBeInstanceOf(Application::class)
        ->and($app->id())->toBe('app-id-1')
        ->and($app->key())->toBe('app-key-1')
        ->and($app->secret())->toBe('app-secret-1')
        ->and($app->allowedOrigins())->toBe(['tenant.ngo.tools'])
        ->and($app->pingInterval())->toBe(60)
        ->and($app->activityTimeout())->toBe(30)
        ->and($app->maxMessageSize())->toBe(10000)
        ->and($app->options())->toBe(['host' => 'ws.ngo.tools', 'port' => 443, 'scheme' => 'https', 'useTLS' => true]);
});

it('lets a registry outage surface as a server error, not InvalidApplication', function () {
    Http::fake(['*websocket-apps*' => Http::response('nope', 500)]);

    expect(fn () => (new ReverbDatabaseApplicationProvider)->findById('app-id-1'))
        ->toThrow(Exception::class, 'Unable to get websocket-apps');
});

it('does not cache a failed lookup', function () {
    Http::fakeSequence('*websocket-apps*')
        ->push([registryApp()], 200)
        ->push([registryApp(), registryApp(['app_id' => 'later-id', 'key' => 'later-key'])], 200);

    expect(fn () => (new ReverbDatabaseApplicationProvider)->findById('later-id'))
        ->toThrow(InvalidApplication::class);

    expect((new ReverbDatabaseApplicationProvider)->findById('later-id')->id())->toBe('later-id');
});

it('caches a resolved app and does not hit the registry again', function () {
    fakeRegistry([registryApp()]);

    $provider = new ReverbDatabaseApplicationProvider;
    $provider->findById('app-id-1');
    $provider->findById('app-id-1');

    Http::assertSentCount(1);
});

it('resolves the env app even when the registry does not contain it', function () {
    fakeRegistry([registryApp()]);
    config(['reverb.apps.apps' => [[
        'key' => 'env-key',
        'secret' => 'env-secret',
        'app_id' => 'env-app-id',
        'allowed_origins' => ['*'],
        'options' => ['host' => 'ws.ngo.tools', 'port' => 443, 'scheme' => 'https', 'useTLS' => true],
        'ping_interval' => 60,
        'activity_timeout' => 30,
        'max_message_size' => 10000,
    ]]]);

    $provider = new ReverbDatabaseApplicationProvider;

    expect($provider->findById('env-app-id')->id())->toBe('env-app-id')
        ->and($provider->findByKey('env-key')->key())->toBe('env-key');
});

it('fetches the app again once the cache ttl has passed and picks up changed origins', function () {
    config(['ngo.websocket-apps-cache-ttl' => 300]);

    Http::fakeSequence('*websocket-apps*')
        ->push([registryApp(['allowed_origins' => ['old-slug.ngo.tools']])], 200)
        ->push([registryApp(['allowed_origins' => ['new-slug.ngo.tools']])], 200);

    $provider = new ReverbDatabaseApplicationProvider;

    expect($provider->findByKey('app-key-1')->allowedOrigins())->toBe(['old-slug.ngo.tools']);

    $this->travel(299)->seconds();
    expect($provider->findByKey('app-key-1')->allowedOrigins())->toBe(['old-slug.ngo.tools']);
    Http::assertSentCount(1);

    $this->travel(2)->seconds();
    expect($provider->findByKey('app-key-1')->allowedOrigins())->toBe(['new-slug.ngo.tools']);
    Http::assertSentCount(2);
});

it('does not hit the registry per connection within the ttl', function () {
    fakeRegistry([registryApp()]);

    $provider = new ReverbDatabaseApplicationProvider;

    foreach (range(1, 10) as $connection) {
        $provider->findByKey('app-key-1');
        $provider->findById('app-id-1');
    }

    Http::assertSentCount(2);
});

it('keeps one entry per app in all() when an app is refreshed', function () {
    config(['ngo.websocket-apps-cache-ttl' => 300]);

    Http::fakeSequence('*websocket-apps*')
        ->push([registryApp(['allowed_origins' => ['old-slug.ngo.tools']])], 200)
        ->push([registryApp(['allowed_origins' => ['new-slug.ngo.tools']])], 200)
        ->push([registryApp(), registryApp(['app_id' => 'app-id-2', 'key' => 'app-key-2'])], 200);

    $provider = new ReverbDatabaseApplicationProvider;
    $provider->findByKey('app-key-1');

    $this->travel(301)->seconds();
    $provider->findByKey('app-key-1');
    $provider->findByKey('app-key-2');

    $apps = $provider->all();

    expect($apps)->toHaveCount(2)
        ->and($apps->map(fn (Application $app) => $app->id())->all())->toBe(['app-id-1', 'app-id-2'])
        ->and($apps->first()->allowedOrigins())->toBe(['new-slug.ngo.tools']);
});

it('reads an allApps entry written by the previous forever cache', function () {
    fakeRegistry([registryApp(['app_id' => 'app-id-2', 'key' => 'app-key-2'])]);

    $legacy = new Application('app-id-1', 'app-key-1', 'secret', 60, 30, ['tenant.ngo.tools'], 10000, []);
    Cache::forever('allApps', collect([$legacy]));

    $provider = new ReverbDatabaseApplicationProvider;
    $provider->findByKey('app-key-2');

    expect($provider->all()->map(fn (Application $app) => $app->id())->all())->toBe(['app-id-1', 'app-id-2']);
});

it('ignores app entries left behind by the previous forever cache', function () {
    fakeRegistry([registryApp(['allowed_origins' => ['new-slug.ngo.tools']])]);

    $stale = new Application('app-id-1', 'app-key-1', 'secret', 60, 30, ['old-slug.ngo.tools'], 10000, []);
    Cache::forever('app-key-app-key-1', $stale);
    Cache::forever('app-app_id-app-id-1', $stale);

    $provider = new ReverbDatabaseApplicationProvider;

    expect($provider->findByKey('app-key-1')->allowedOrigins())->toBe(['new-slug.ngo.tools'])
        ->and($provider->findById('app-id-1')->allowedOrigins())->toBe(['new-slug.ngo.tools']);
});
