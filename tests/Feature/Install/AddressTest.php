<?php

use App\Support\Domains;
use App\Support\Settings;
use Illuminate\Http\Middleware\TrustProxies;

beforeEach(function () {
    Settings::put([
        'primary_domain' => 'lms.contoh.sch.id',
        'custom_domains' => ['elearning.contoh.or.id'],
        'force_https' => true,
    ]);
});

afterEach(fn () => TrustProxies::flushState());

test('the local network, the primary domain and custom domains all work at the same time', function (string $url) {
    $this->get($url)->assertOk();
})->with([
    'http://localhost/login',
    'http://192.168.1.10/login',
    'http://10.0.0.5:8080/login',
    'http://komputer-lab/login',
    'http://falcon.sekolah.lan/login',
    'https://lms.contoh.sch.id/login',
    'https://elearning.contoh.or.id/login',
]);

test('other host names are refused', function (string $url) {
    $this->get($url)->assertStatus(421);
})->with([
    'http://evil.example.com/login',
    'https://lms.contoh.sch.id.evil.com/login',
    'http://203.0.113.9/login',
    'http://8.8.8.8/login',
]);

test('every host is accepted until a domain is configured', function () {
    Settings::put(['primary_domain' => null, 'custom_domains' => [], 'force_https' => false]);

    $this->get('http://anything.example.com/login')->assertOk();
});

test('public domains are moved to HTTPS while local addresses stay on HTTP', function () {
    $this->get('http://lms.contoh.sch.id/login?a=1')->assertRedirect('https://lms.contoh.sch.id/login?a=1');
    $this->post('http://elearning.contoh.or.id/login')->assertStatus(307);
    $this->get('http://192.168.1.10/login')->assertOk();
});

test('behind a trusted proxy such as a Cloudflare Tunnel the forwarded scheme counts', function () {
    $headers = ['X-Forwarded-Proto' => 'https'];

    // Not trusted: anyone can send this header, so it is ignored.
    $this->get('http://lms.contoh.sch.id/login', $headers)->assertRedirect();

    TrustProxies::at(['127.0.0.1']);
    $this->get('http://lms.contoh.sch.id/login', $headers)->assertOk();
});

test('the web server may only get certificates for configured public domains', function () {
    $ask = fn (string $domain, string $from = '127.0.0.1') => $this
        ->withServerVariables(['REMOTE_ADDR' => $from])
        ->get('/_falcon/tls-check?domain='.$domain);

    $ask('lms.contoh.sch.id')->assertOk();
    $ask('elearning.contoh.or.id')->assertOk();
    $ask('evil.example.com')->assertNotFound();
    $ask('localhost')->assertNotFound();
    $ask('lms.contoh.sch.id', '192.168.1.20')->assertNotFound();
});

test('typed addresses are reduced to a domain name', function (string $input, ?string $domain) {
    expect(Domains::normalize($input))->toBe($domain);
})->with([
    ['https://LMS.Sekolah.sch.id/login', 'lms.sekolah.sch.id'],
    ['lms.sekolah.sch.id:443', 'lms.sekolah.sch.id'],
    ['lms.sekolah.sch.id.', 'lms.sekolah.sch.id'],
    ['sekolah', null],
    ['192.168.1.1', null],
    ['lms sekolah.id', null],
    ['-lms.sekolah.id', null],
    ['lms.sekolah.id;rm -rf', null],
]);
