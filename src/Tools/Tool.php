<?php

namespace WebtopUs\Admin\Tools;

use Closure;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Symfony\Component\Console\Output\BufferedOutput;
use Throwable;
use WebtopUs\Admin\Support\IconNames;

/**
 * A button on the Tools screen that runs code of the app's own, such as clearing a cache.
 *
 * The browser only ever sends the tool's key. What runs is fixed here, by handle() or command(), so no request can choose a command or its arguments.
 */
final class Tool
{
    private string|Closure|null $label = null;

    private string|Closure|null $description = null;

    private string|Closure|null $group = null;

    private string $icon = 'wrench';

    private string|Closure|null $confirmation = null;

    private bool $isDangerous = false;

    /** @var (Closure(): bool)|null */
    private ?Closure $visibility = null;

    private ?Closure $handler = null;

    private function __construct(public readonly string $key) {}

    /**
     * Start a tool. The key names it in the request, so it must be a lowercase slug, such as `rebuild-sitemap`.
     *
     * @throws InvalidArgumentException When the key is not a lowercase slug.
     */
    public static function make(string $key): self
    {
        if (preg_match('/^[a-z0-9]+(?:[-_][a-z0-9]+)*$/', $key) !== 1) {
            throw new InvalidArgumentException("The tool [{$key}] must be a lowercase slug, such as rebuild-sitemap.");
        }

        return new self($key);
    }

    /**
     * The button's text. Pass a closure, such as fn () => __('Rebuild sitemap'), so it follows the admin's language.
     * Without one, the key is used, such as Rebuild Sitemap for `rebuild-sitemap`.
     *
     * @param  string|(Closure(): string)  $label
     */
    public function label(string|Closure $label): self
    {
        $this->label = $label;

        return $this;
    }

    /**
     * A line under the label. A closure is read each time the screen loads, so it can say something current, such as when the sitemap was last built.
     *
     * @param  string|(Closure(): ?string)  $description
     */
    public function description(string|Closure $description): self
    {
        $this->description = $description;

        return $this;
    }

    /**
     * The heading the tool is listed under. Tools sharing a heading are listed together, in the order they were registered.
     * Without one, the tool is listed under Other.
     *
     * @param  string|(Closure(): string)  $group
     */
    public function group(string|Closure $group): self
    {
        $this->group = $group;

        return $this;
    }

    /**
     * The tool's icon, any Lucide icon name.
     *
     * @throws InvalidArgumentException For a name that is not a Lucide icon.
     */
    public function icon(string $icon): self
    {
        $this->icon = IconNames::checked($icon);

        return $this;
    }

    /**
     * Ask before running, with this text, or a general question when it is true.
     *
     * @param  string|bool|(Closure(): string)  $text
     */
    public function confirm(string|bool|Closure $text = true): self
    {
        $this->confirmation = match (true) {
            $text === false => null,
            $text === true => fn (): string => __('admin::ui.tools_confirm_body'),
            default => $text,
        };

        return $this;
    }

    /**
     * Mark the tool as disruptive, so its button and question are red. It also asks before running.
     */
    public function dangerous(bool $isDangerous = true): self
    {
        $this->isDangerous = $isDangerous;

        if ($isDangerous && $this->confirmation === null) {
            $this->confirm();
        }

        return $this;
    }

    /**
     * Show the tool only while this returns true, such as Turn off maintenance mode only while it is on. It is checked again before the tool runs.
     *
     * @param  Closure(): bool  $callback
     */
    public function visibleWhen(Closure $callback): self
    {
        $this->visibility = $callback;

        return $this;
    }

    /**
     * The code that runs. Return a message, a ToolResult, or nothing for a general success message.
     * It is called through the container, so it can type-hint services. An exception is reported and shown as a failure, with its message as the output.
     */
    public function handle(Closure $handler): self
    {
        $this->handler = $handler;

        return $this;
    }

    /**
     * Run an Artisan command with fixed arguments, and show what it printed. A non-zero exit code is a failure.
     *
     * @param  array<string, mixed>  $parameters
     */
    public function command(string $command, array $parameters = []): self
    {
        return $this->handle(function () use ($command, $parameters): ToolResult {
            $output = new BufferedOutput;
            $exitCode = Artisan::call($command, $parameters, $output);
            $text = trim($output->fetch());

            return $exitCode === 0
                ? ToolResult::success()->withOutput($text)
                : ToolResult::failure(__('admin::ui.tools_failed'))->withOutput($text);
        });
    }

    public function isVisible(): bool
    {
        return $this->visibility === null || ($this->visibility)();
    }

    /**
     * Run the tool. Never throws: a failure, an exception included, comes back as a failed result.
     */
    public function run(): ToolResult
    {
        if ($this->handler === null) {
            return ToolResult::failure(__('admin::ui.tools_failed'));
        }

        try {
            $result = app()->call($this->handler);
        } catch (Throwable $exception) {
            report($exception);

            return ToolResult::failure(__('admin::ui.tools_failed'))->withOutput($exception->getMessage());
        }

        return match (true) {
            $result instanceof ToolResult => $result,
            is_string($result) => ToolResult::success($result),
            default => ToolResult::success(),
        };
    }

    public function resolveLabel(): string
    {
        if ($this->label instanceof Closure) {
            return ($this->label)();
        }

        return $this->label ?? Str::headline($this->key);
    }

    public function resolveGroup(): string
    {
        if ($this->group instanceof Closure) {
            return ($this->group)();
        }

        return $this->group ?? __('admin::ui.tools_group_other');
    }

    /**
     * @return array{key: string, label: string, description: ?string, group: string, icon: string, confirm: ?string, dangerous: bool}
     */
    public function toDefinition(): array
    {
        $description = $this->description instanceof Closure ? ($this->description)() : $this->description;
        $confirmation = $this->confirmation instanceof Closure ? ($this->confirmation)() : $this->confirmation;

        return [
            'key' => $this->key,
            'label' => $this->resolveLabel(),
            'description' => $description,
            'group' => $this->resolveGroup(),
            'icon' => $this->icon,
            'confirm' => $confirmation,
            'dangerous' => $this->isDangerous,
        ];
    }
}
