<?php

namespace Tests\Feature;

use Tests\TestCase;

class TrustedProxyTest extends TestCase
{
    // In production, HTTPS ends at Cloudflare and cloudflared reaches the app over plain HTTP,
    // telling it the original scheme in X-Forwarded-Proto. The app must build https URLs,
    // or the browser blocks the http asset links on an https page.
    public function test_urls_use_the_scheme_the_proxy_forwards()
    {
        $response = $this->withServerVariables(['REMOTE_ADDR' => '172.18.0.5'])
            ->withHeaders(['X-Forwarded-Proto' => 'https', 'X-Forwarded-Host' => 'pixelforge.example.test'])
            ->get('/');

        $response->assertRedirect('https://pixelforge.example.test/generate');
    }
}
