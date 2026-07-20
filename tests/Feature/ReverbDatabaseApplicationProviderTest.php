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
