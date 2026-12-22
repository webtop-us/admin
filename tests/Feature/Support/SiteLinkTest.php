<?php

use WebtopUs\Admin\Support\SiteLink;
use WebtopUs\Admin\Tests\Fixtures\User;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

it('links to the main page of the site by default', function () {
    expect(SiteLink::url())->toBe(url('/'));
});

it('turns a path into a URL on the site', function (string $path) {
    config()->set('admin.site_url', $path);

    expect(SiteLink::url())->toBe(url('/shop'));
})->with(['/shop', 'shop', ' /shop ']);

it('keeps a full address as it is', function () {
    config()->set('admin.site_url', 'https://www.example.test/en');

    expect(SiteLink::url())->toBe('https://www.example.test/en');
});

it('starts from the app URL when the admin has a domain of its own', function () {
    config()->set('app.url', 'https://example.test/');
    config()->set('admin.domain', 'admin.example.test');

    expect(SiteLink::url())->toBe('https://example.test/');
});

it('gives no link when the setting is off or is not a web address', function (mixed $value) {
    config()->set('admin.site_url', $value);

    expect(SiteLink::url())->toBeNull();
})->with([false, null, '', '  ', 'javascript:alert(1)', '//example.test']);

it('gives no link when it would open the admin itself', function () {
    config()->set('admin.site_url', '/admin/');

    expect(SiteLink::url())->toBeNull();
});

it('passes the frontend the address of the site', function () {
    configureHostApplication();
    actingAs(User::named('viewer'), 'admin');

    get(route('admin.app'))->assertOk()->assertViewHas('config.siteUrl', url('/'));

    config()->set('admin.site_url', false);

    get(route('admin.app'))->assertOk()->assertViewHas('config.siteUrl', null);
});
