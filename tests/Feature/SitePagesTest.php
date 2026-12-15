<?php

namespace Tests\Feature;

use Tests\TestCase;

class SitePagesTest extends TestCase
{
    public function test_the_default_pages_are_shipped(): void
    {
        $welcome = (string) file_get_contents(base_path('deploy/pages/welcome.html'));
        $suspended = (string) file_get_contents(base_path('deploy/pages/suspended.html'));
        $error = (string) file_get_contents(base_path('deploy/pages/error.html'));

        $this->assertStringContainsString('__DOMAIN__', $welcome);
        $this->assertStringContainsString('Welcome to __DOMAIN__', $welcome);
        $this->assertStringContainsString('This website is suspended', $suspended);
        $this->assertStringContainsString('__CODE__', $error);
        $this->assertStringContainsString('__TITLE__', $error);
        $this->assertStringContainsString('__TEXT__', $error);
    }

    public function test_both_vhost_templates_use_the_friendly_error_pages(): void
    {
        $codes = [400, 401, 403, 404, 410, 429, 500, 502, 503, 504];
        $helper = (string) file_get_contents(base_path('deploy/freenetly-helper'));

        foreach (['deploy/vhost.stub', 'deploy/vhost-ssl.stub'] as $file) {
            $vhost = (string) file_get_contents(base_path($file));

            $this->assertStringContainsString('Alias /__freenetly-errors /var/www/freenetly-errors', $vhost);

            foreach ($codes as $code) {
                $this->assertStringContainsString("ErrorDocument {$code} /__freenetly-errors/{$code}.html", $vhost);
                $this->assertStringContainsString("{$code}|", $helper);
            }
        }
    }

    public function test_the_helper_and_installer_prepare_the_pages(): void
    {
        $helper = (string) file_get_contents(base_path('deploy/freenetly-helper'));
        $installer = (string) file_get_contents(base_path('install.sh'));

        $this->assertStringContainsString('pages:refresh)', $helper);
        $this->assertStringContainsString('refresh_pages', $helper);
        $this->assertStringContainsString('$PAGES_DIR/welcome.html', $helper);
        $this->assertStringContainsString('$PAGES_DIR/suspended.html', $helper);

        $this->assertStringContainsString('deploy/pages/welcome.html', $installer);
        $this->assertStringContainsString('deploy/pages/suspended.html', $installer);
        $this->assertStringContainsString('deploy/pages/error.html', $installer);
        $this->assertStringContainsString('pages:refresh', $installer);
    }
}
