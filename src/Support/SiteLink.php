<?php

namespace WebtopUs\Admin\Support;

/**
 * The host's public site, from `admin.site_url`, which the topbar's View site button opens.
 */
class SiteLink
{
    /**
     * The site's address, or null when there is no button: the setting is off, is not a web address, or is the admin itself.
     */
    public static function url(): ?string
    {
        $value = config('admin.site_url');

        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        $url = self::resolve(trim($value));

        if ($url === null || rtrim($url, '/') === rtrim(route('admin.app'), '/')) {
            return null;
        }

        return $url;
    }

    /**
     * Keep a full web address as it is, and turn a path into a URL on the host's site.
     *
     * An admin on its own domain is not on the site's domain, so its paths start from `app.url` rather than from the request.
     */
    private static function resolve(string $value): ?string
    {
        if (preg_match('#^https?://#i', $value) === 1) {
            return $value;
        }

        // Anything else with a scheme, such as javascript:, or a protocol-relative address.
        if (preg_match('#^([a-z][a-z0-9+.-]*:|//)#i', $value) === 1) {
            return null;
        }

        $path = '/'.ltrim($value, '/');

        return config('admin.domain') === null
            ? url($path)
            : rtrim((string) config('app.url'), '/').$path;
    }
}
