<?php

namespace WebtopUs\Admin\Tools;

use Symfony\Component\HttpFoundation\Cookie;

/**
 * What the Tools screen shows after a tool runs: a message, whether it failed, and any text the tool printed.
 */
final class ToolResult
{
    private ?string $output = null;

    /** @var list<Cookie> */
    private array $cookies = [];

    private function __construct(public readonly bool $failed, public readonly ?string $message) {}

    /**
     * The tool worked. Without a message, the screen says it ran.
     */
    public static function success(?string $message = null): self
    {
        return new self(false, $message);
    }

    public static function failure(string $message): self
    {
        return new self(true, $message);
    }

    /**
     * Text to show under the message, such as a command's output.
     */
    public function withOutput(?string $output): self
    {
        $this->output = $output === null || trim($output) === '' ? null : $output;

        return $this;
    }

    /**
     * A cookie for the response, such as the maintenance mode bypass cookie.
     */
    public function withCookie(Cookie $cookie): self
    {
        $this->cookies[] = $cookie;

        return $this;
    }

    public function output(): ?string
    {
        return $this->output;
    }

    /**
     * @return list<Cookie>
     */
    public function cookies(): array
    {
        return $this->cookies;
    }

    /**
     * @return array{failed: bool, message: ?string, output: ?string}
     */
    public function toArray(): array
    {
        return ['failed' => $this->failed, 'message' => $this->message, 'output' => $this->output];
    }
}
