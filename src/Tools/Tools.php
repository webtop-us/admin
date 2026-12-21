<?php

namespace WebtopUs\Admin\Tools;

use Closure;
use Illuminate\Foundation\Http\MaintenanceModeBypassCookie;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Throwable;
use WebtopUs\Admin\Admin;

/**
 * The Tools screen, from `admin.tools`: the built-in tools for caches, the queue, storage and maintenance mode, then the host's own from Admin::tools().
 *
 * The `viewAdminTools` gate opens it and `runAdminTools` runs tools. Both allow every admin by default, and while roles are on they also need
 * `tools.view` and `tools.run`, which only super roles hold until a role is given them.
 */
final class Tools
{
    /** The gate for opening the screen, and with roles the `tools.view` permission. */
    public const string VIEW_GATE = 'viewAdminTools';

    /** The gate for running tools, and with roles the `tools.run` permission. */
    public const string RUN_GATE = 'runAdminTools';

    /** Built-in tools, in the order the screen lists them. */
    public const array BUILT_IN = [
        'optimize',
        'optimize-clear',
        'cache-clear',
        'config-cache',
        'config-clear',
        'route-cache',
        'route-clear',
        'view-cache',
        'view-clear',
        'event-cache',
        'event-clear',
        'queue-restart',
        'storage-link',
        'maintenance-on',
        'maintenance-off',
    ];

    public static function isEnabled(): bool
    {
        return (bool) config('admin.tools.enabled');
    }

    /**
     * What the user may do on the screen, or null when it is off or they may not open it.
     *
     * @return array{run: bool}|null
     */
    public static function abilitiesFor(mixed $user): ?array
    {
        if (! self::isEnabled() || $user === null || ! Gate::forUser($user)->allows(self::VIEW_GATE)) {
            return null;
        }

        return ['run' => Gate::forUser($user)->allows(self::RUN_GATE)];
    }

    /**
     * Every tool, built-in ones first, without the built-in ones `admin.tools.except` names. A host tool with a built-in key replaces it in its place.
     *
     * @return list<Tool>
     */
    public static function all(): array
    {
        $hidden = (array) config('admin.tools.except', []);
        $tools = [];

        foreach (self::builtIn() as $tool) {
            if (! in_array($tool->key, $hidden, true)) {
                $tools[$tool->key] = $tool;
            }
        }

        foreach (app(Admin::class)->registeredTools() as $tool) {
            $tools[$tool->key] = $tool;
        }

        return array_values($tools);
    }

    /**
     * The tools shown now, leaving out those whose visibleWhen() is false.
     *
     * @return list<Tool>
     */
    public static function visible(): array
    {
        return array_values(array_filter(self::all(), fn (Tool $tool): bool => $tool->isVisible()));
    }

    /**
     * The tool with this key, if it is shown now.
     */
    public static function find(string $key): ?Tool
    {
        foreach (self::visible() as $tool) {
            if ($tool->key === $key) {
                return $tool;
            }
        }

        return null;
    }

    /**
     * What the screen shows above the tools: which caches are built, the drivers, the storage link and maintenance mode.
     *
     * @return list<array{key: string, label: string, value: string, tone: 'on'|'off'|'warning'|null}>
     */
    public static function status(): array
    {
        $isDown = app()->maintenanceMode()->active();

        return [
            self::state('config', app()->configurationIsCached()),
            self::state('routes', app()->routesAreCached()),
            self::state('events', app()->eventsAreCached()),
            ['key' => 'views', 'label' => __('admin::ui.tools_status_views'), 'value' => (string) self::compiledViewCount(), 'tone' => null],
            ['key' => 'cache', 'label' => __('admin::ui.tools_status_cache'), 'value' => self::driverName('cache.default'), 'tone' => null],
            ['key' => 'queue', 'label' => __('admin::ui.tools_status_queue'), 'value' => self::driverName('queue.default'), 'tone' => null],
            [
                'key' => 'storage',
                'label' => __('admin::ui.tools_status_storage'),
                'value' => __(self::isStorageLinked() ? 'admin::ui.tools_linked' : 'admin::ui.tools_not_linked'),
                'tone' => self::isStorageLinked() ? 'on' : 'off',
            ],
            [
                'key' => 'maintenance',
                'label' => __('admin::ui.tools_status_maintenance'),
                'value' => __($isDown ? 'admin::ui.tools_on' : 'admin::ui.tools_off'),
                'tone' => $isDown ? 'warning' : 'off',
            ],
        ];
    }

    /**
     * The link that lets a browser past maintenance mode, while it is on with a secret.
     */
    public static function maintenanceBypassUrl(): ?string
    {
        $maintenance = app()->maintenanceMode();

        if (! $maintenance->active()) {
            return null;
        }

        try {
            $secret = $maintenance->data()['secret'] ?? null;
        } catch (Throwable) {
            return null;
        }

        return is_string($secret) && $secret !== '' ? url($secret) : null;
    }

    /**
     * @return list<Tool>
     */
    private static function builtIn(): array
    {
        $caches = fn (): string => __('admin::ui.tools_group_caches');
        $queue = fn (): string => __('admin::ui.tools_group_queue');
        $storage = fn (): string => __('admin::ui.tools_group_storage');
        $maintenance = fn (): string => __('admin::ui.tools_group_maintenance');

        return [
            self::builtInTool('optimize', 'zap', $caches)->command('optimize')->confirm(fn (): string => __('admin::ui.tools_optimize_confirm')),
            self::builtInTool('optimize-clear', 'eraser', $caches)->command('optimize:clear'),
            self::builtInTool('cache-clear', 'database-zap', $caches)->command('cache:clear')->dangerous()->confirm(fn (): string => __('admin::ui.tools_cache_clear_confirm')),
            self::builtInTool('config-cache', 'settings', $caches)->command('config:cache')->confirm(fn (): string => __('admin::ui.tools_config_cache_confirm')),
            self::builtInTool('config-clear', 'settings', $caches)->command('config:clear'),
            self::builtInTool('route-cache', 'route', $caches)->command('route:cache'),
            self::builtInTool('route-clear', 'route', $caches)->command('route:clear'),
            self::builtInTool('view-cache', 'file-code', $caches)->command('view:cache'),
            self::builtInTool('view-clear', 'file-code', $caches)->command('view:clear'),
            self::builtInTool('event-cache', 'radio', $caches)->command('event:cache'),
            self::builtInTool('event-clear', 'radio', $caches)->command('event:clear'),
            self::builtInTool('queue-restart', 'refresh-cw', $queue)->command('queue:restart')->confirm(fn (): string => __('admin::ui.tools_queue_restart_confirm')),
            self::builtInTool('storage-link', 'link', $storage)->command('storage:link')->visibleWhen(fn (): bool => ! self::isStorageLinked()),
            self::builtInTool('maintenance-on', 'construction', $maintenance)
                ->handle(fn (): ToolResult => self::turnOnMaintenance())
                ->dangerous()
                ->confirm(fn (): string => __('admin::ui.tools_maintenance_on_confirm'))
                ->visibleWhen(fn (): bool => ! app()->maintenanceMode()->active()),
            self::builtInTool('maintenance-off', 'circle-check', $maintenance)
                ->command('up')
                ->description(fn (): string => self::maintenanceBypassUrl() === null
                    ? __('admin::ui.tools_maintenance_off_description')
                    : __('admin::ui.tools_maintenance_off_bypass', ['url' => self::maintenanceBypassUrl()]))
                ->visibleWhen(fn (): bool => app()->maintenanceMode()->active()),
        ];
    }

    /**
     * @param  Closure(): string  $group
     */
    private static function builtInTool(string $key, string $icon, Closure $group): Tool
    {
        $name = str_replace('-', '_', $key);

        return Tool::make($key)
            ->label(fn (): string => __("admin::ui.tools_{$name}"))
            ->description(fn (): string => __("admin::ui.tools_{$name}_description"))
            ->group($group)
            ->icon($icon);
    }

    /**
     * Turn on maintenance mode with a new secret, and give this browser the bypass cookie, so the admin who turned it on keeps working.
     * Other browsers get past it by opening the bypass link once.
     */
    private static function turnOnMaintenance(): ToolResult
    {
        $secret = Str::random(40);
        $exitCode = Artisan::call('down', ['--secret' => $secret]);

        if ($exitCode !== 0 || ! app()->maintenanceMode()->active()) {
            return ToolResult::failure(__('admin::ui.tools_failed'))->withOutput(Artisan::output());
        }

        return ToolResult::success(__('admin::ui.tools_maintenance_on_done', ['url' => url($secret)]))
            ->withCookie(MaintenanceModeBypassCookie::create($secret));
    }

    /**
     * @return array{key: string, label: string, value: string, tone: 'on'|'off'}
     */
    private static function state(string $key, bool $isCached): array
    {
        return [
            'key' => $key,
            'label' => __("admin::ui.tools_status_{$key}"),
            'value' => __($isCached ? 'admin::ui.tools_cached' : 'admin::ui.tools_not_cached'),
            'tone' => $isCached ? 'on' : 'off',
        ];
    }

    private static function driverName(string $key): string
    {
        $name = config($key);

        return is_string($name) && $name !== '' ? $name : '—';
    }

    private static function compiledViewCount(): int
    {
        $directory = config('view.compiled');

        if (! is_string($directory) || ! is_dir($directory)) {
            return 0;
        }

        return count(glob($directory.DIRECTORY_SEPARATOR.'*.php') ?: []);
    }

    /**
     * Whether every link in `filesystems.links` exists, as storage:link makes them.
     */
    private static function isStorageLinked(): bool
    {
        $links = config('filesystems.links');
        $links = is_array($links) && $links !== [] ? $links : [public_path('storage') => storage_path('app/public')];

        foreach (array_keys($links) as $link) {
            if (! is_string($link) || ! file_exists($link)) {
                return false;
            }
        }

        return true;
    }
}
