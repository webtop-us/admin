<?php

use Illuminate\Contracts\Config\Repository;
use Illuminate\Foundation\Http\MaintenanceModeBypassCookie;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Gate;
use WebtopUs\Admin\Facades\Admin;
use WebtopUs\Admin\Roles\Roles;
use WebtopUs\Admin\Tests\Fixtures\PostResource;
use WebtopUs\Admin\Tools\Tool;
use WebtopUs\Admin\Tools\ToolResult;
use WebtopUs\Admin\Tools\Tools;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

beforeEach(function () {
    config()->set('admin.tools', ['enabled' => true, 'except' => []]);
    Admin::resources([PostResource::class]);
});

afterEach(function () {
    if (app()->maintenanceMode()->active()) {
        Artisan::call('up');
    }
});

it('lists the built-in tools under their headings, with the status', function () {
    actingAs(createAdminUser(), 'admin');

    $response = getJson(route('admin.api.tools.index'))->assertOk();

    expect($response->json('data.*.key'))->toBe(array_values(array_diff(Tools::BUILT_IN, ['maintenance-off'])))
        ->and(array_values(array_unique($response->json('data.*.group'))))->toBe(['Caches', 'Queue', 'Storage', 'Maintenance'])
        ->and($response->json('status.*.key'))->toBe(['config', 'routes', 'events', 'views', 'cache', 'queue', 'storage', 'maintenance'])
        ->and(collect($response->json('data'))->firstWhere('key', 'cache-clear'))->toMatchArray([
            'label' => 'Clear the application cache',
            'icon' => 'database-zap',
            'dangerous' => true,
        ])
        ->and(collect($response->json('data'))->firstWhere('key', 'route-cache')['confirm'])->toBeNull()
        ->and(collect($response->json('data'))->firstWhere('key', 'config-cache')['confirm'])->toContain('env()');

    $response->assertJsonPath('status.0.value', 'Not cached')
        ->assertJsonPath('status.7.value', 'Off')
        ->assertJsonPath('maintenance_bypass_url', null);
});

it('leaves out the built-in tools named in except, and adds the host\'s own after them', function () {
    config()->set('admin.tools.except', ['maintenance-on', 'queue-restart']);
    Admin::tools([
        Tool::make('rebuild-sitemap')->label('Rebuild sitemap')->description(fn (): string => 'Built today')->group('SEO')->icon('map'),
        Tool::make('cache-clear')->label('Clear the shop cache')->handle(fn (): string => 'Shop cache cleared'),
    ]);
    actingAs(createAdminUser(), 'admin');

    $tools = collect(getJson(route('admin.api.tools.index'))->assertOk()->json('data'))->keyBy('key');

    expect($tools->keys()->all())->not->toContain('maintenance-on', 'queue-restart')
        ->and($tools->keys()->last())->toBe('rebuild-sitemap')
        ->and($tools['rebuild-sitemap'])->toMatchArray(['label' => 'Rebuild sitemap', 'description' => 'Built today', 'group' => 'SEO', 'icon' => 'map', 'confirm' => null])
        ->and($tools['cache-clear']['label'])->toBe('Clear the shop cache')
        ->and($tools['cache-clear']['group'])->toBe('Other');

    postJson(route('admin.api.tools.run', 'cache-clear'))->assertOk()->assertExactJson(['failed' => false, 'message' => 'Shop cache cleared', 'output' => null]);
    postJson(route('admin.api.tools.run', 'queue-restart'))->assertNotFound();
});

it('runs an Artisan command and shows what it printed', function () {
    Artisan::command('admin-test:greet', fn () => $this->info('Hello from the command'));
    Artisan::command('admin-test:fail', function () {
        $this->error('Something broke');

        return 1;
    });
    Admin::tools([
        Tool::make('greet')->command('admin-test:greet'),
        Tool::make('fail')->command('admin-test:fail'),
    ]);
    actingAs(createAdminUser(), 'admin');

    postJson(route('admin.api.tools.run', 'greet'))
        ->assertOk()
        ->assertJsonPath('failed', false)
        ->assertJsonPath('message', null)
        ->assertJsonPath('output', 'Hello from the command');

    postJson(route('admin.api.tools.run', 'fail'))
        ->assertOk()
        ->assertJsonPath('failed', true)
        ->assertJsonPath('message', 'The tool failed.')
        ->assertJsonPath('output', 'Something broke');
});

it('runs a built-in cache tool', function () {
    actingAs(createAdminUser(), 'admin');

    postJson(route('admin.api.tools.run', 'view-clear'))
        ->assertOk()
        ->assertJsonPath('failed', false)
        ->assertJsonPath('output', fn (?string $output): bool => str_contains((string) $output, 'Compiled views cleared'));
});

it('reports a tool that throws and shows it as failed', function () {
    Exceptions::fake();
    Admin::tools([Tool::make('broken')->handle(fn () => throw new RuntimeException('Disk is full'))]);
    actingAs(createAdminUser(), 'admin');

    postJson(route('admin.api.tools.run', 'broken'))
        ->assertOk()
        ->assertExactJson(['failed' => true, 'message' => 'The tool failed.', 'output' => 'Disk is full']);

    Exceptions::assertReported(RuntimeException::class);
});

it('takes a result from the handler, which can type-hint services', function () {
    Admin::tools([Tool::make('sync')->handle(fn (Repository $config): ToolResult => ToolResult::failure('The shop is offline.')->withOutput($config->get('app.name')))]);
    config()->set('app.name', 'Ember Roasters');
    actingAs(createAdminUser(), 'admin');

    postJson(route('admin.api.tools.run', 'sync'))->assertOk()->assertExactJson(['failed' => true, 'message' => 'The shop is offline.', 'output' => 'Ember Roasters']);
});

it('refuses a tool that is hidden now or unknown', function () {
    $ran = false;
    Admin::tools([Tool::make('hidden')->visibleWhen(fn (): bool => false)->handle(function () use (&$ran): void {
        $ran = true;
    })]);
    actingAs(createAdminUser(), 'admin');

    postJson(route('admin.api.tools.run', 'hidden'))->assertNotFound();
    postJson(route('admin.api.tools.run', 'maintenance-off'))->assertNotFound();
    postJson(route('admin.api.tools.run', 'migrate'))->assertNotFound();

    expect($ran)->toBeFalse()
        ->and(collect(getJson(route('admin.api.tools.index'))->json('data'))->pluck('key'))->not->toContain('hidden');
});

it('turns maintenance mode on with a bypass cookie for this browser, and off again', function () {
    actingAs(createAdminUser(), 'admin');

    $response = postJson(route('admin.api.tools.run', 'maintenance-on'))->assertOk()->assertJsonPath('failed', false);
    $secret = app()->maintenanceMode()->data()['secret'];
    $cookie = $response->getCookie('laravel_maintenance', decrypt: false);

    expect(app()->maintenanceMode()->active())->toBeTrue()
        ->and($secret)->toBeString()->toHaveLength(40)
        ->and($response->json('message'))->toContain(url($secret))
        ->and($cookie)->not->toBeNull()
        ->and(MaintenanceModeBypassCookie::isValid((string) $cookie->getValue(), $secret))->toBeTrue();

    getJson(route('admin.api.tools.index'))->assertServiceUnavailable();

    $listing = $this->withCredentials()->withUnencryptedCookie('laravel_maintenance', (string) $cookie->getValue())
        ->getJson(route('admin.api.tools.index'))
        ->assertOk()
        ->assertJsonPath('maintenance_bypass_url', url($secret))
        ->assertJsonPath('status.7.value', 'On');

    expect($listing->json('data.*.key'))->toContain('maintenance-off')->not->toContain('maintenance-on');

    $this->withCredentials()->withUnencryptedCookie('laravel_maintenance', (string) $cookie->getValue())
        ->postJson(route('admin.api.tools.run', 'maintenance-off'))
        ->assertOk()
        ->assertJsonPath('failed', false);

    expect(app()->maintenanceMode()->active())->toBeFalse();
});

it('refuses guests', function () {
    getJson(route('admin.api.tools.index'))->assertUnauthorized();
    postJson(route('admin.api.tools.run', 'view-clear'))->assertUnauthorized();
});

it('returns 404 while it is off, and the page has no link', function () {
    config()->set('admin.tools.enabled', false);
    actingAs(createAdminUser(), 'admin');

    getJson(route('admin.api.tools.index'))->assertNotFound();
    postJson(route('admin.api.tools.run', 'view-clear'))->assertNotFound();
    expect(get(route('admin.app'))->assertOk()->viewData('config')['tools'])->toBeNull();
});

it('is open to every admin while roles are off', function () {
    actingAs(createAdminUser(), 'admin');

    getJson(route('admin.api.tools.index'))->assertOk()->assertJsonPath('abilities', ['run' => true]);
    expect(get(route('admin.app'))->assertOk()->viewData('config')['tools'])->toBe(['run' => true]);
});

it('follows the host\'s gates', function () {
    Gate::define(Tools::RUN_GATE, fn (): bool => false);
    actingAs(createAdminUser(), 'admin');

    getJson(route('admin.api.tools.index'))->assertOk()->assertJsonPath('abilities', ['run' => false]);
    postJson(route('admin.api.tools.run', 'view-clear'))->assertForbidden();
    expect(get(route('admin.app'))->assertOk()->viewData('config')['tools'])->toBe(['run' => false]);

    Gate::define(Tools::VIEW_GATE, fn (): bool => false);

    getJson(route('admin.api.tools.index'))->assertForbidden();
    expect(get(route('admin.app'))->assertOk()->viewData('config')['tools'])->toBeNull();
});

it('is closed to admins without the tool permissions while roles are on', function () {
    config()->set('admin.roles.enabled', true);
    $editor = createAdminUser('editor@example.test');
    giveRole($editor, ['posts.view', 'posts.update']);
    actingAs($editor, 'admin');

    getJson(route('admin.api.tools.index'))->assertForbidden();
    postJson(route('admin.api.tools.run', 'view-clear'))->assertForbidden();
    expect(get(route('admin.app'))->assertOk()->viewData('config')['tools'])->toBeNull();
});

it('needs each tool permission while roles are on', function () {
    config()->set('admin.roles.enabled', true);
    $admin = createAdminUser();
    $role = giveRole($admin, [Roles::VIEW_TOOLS]);
    actingAs($admin, 'admin');

    getJson(route('admin.api.tools.index'))->assertOk()->assertJsonPath('abilities', ['run' => false]);
    postJson(route('admin.api.tools.run', 'view-clear'))->assertForbidden();

    $role->update(['permissions' => [Roles::VIEW_TOOLS, Roles::RUN_TOOLS]]);
    $admin->unsetRelation('adminRoles');

    postJson(route('admin.api.tools.run', 'view-clear'))->assertOk()->assertJsonPath('failed', false);
});

it('is open to super admins while roles are on', function () {
    config()->set('admin.roles.enabled', true);
    $superAdmin = createAdminUser('super@example.test');
    giveRole($superAdmin, isSuper: true);
    actingAs($superAdmin, 'admin');

    getJson(route('admin.api.tools.index'))->assertOk()->assertJsonPath('abilities', ['run' => true]);
    expect(get(route('admin.app'))->assertOk()->viewData('config')['tools'])->toBe(['run' => true]);
});

it('offers the tool permissions on the Roles screen only while the screen is on', function () {
    config()->set('admin.roles.enabled', true);

    expect(Roles::permissionNames())->toContain(Roles::VIEW_TOOLS, Roles::RUN_TOOLS);

    config()->set('admin.tools.enabled', false);

    expect(Roles::permissionNames())->not->toContain(Roles::VIEW_TOOLS)
        ->and(fn () => Admin::permission(Roles::RUN_TOOLS, 'Mine'))->toThrow(InvalidArgumentException::class);
});

it('refuses keys that are not slugs and icons that do not exist', function () {
    expect(fn () => Tool::make('Clear Cache'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => Tool::make('clear')->icon('no-such-icon'))->toThrow(InvalidArgumentException::class);
});
