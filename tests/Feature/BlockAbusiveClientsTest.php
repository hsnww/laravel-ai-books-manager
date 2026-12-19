<?php

namespace Tests\Feature;

use Tests\TestCase;

class BlockAbusiveClientsTest extends TestCase
{
    private function visit(string $ip)
    {
        // يمر عبر TrustProxies كما في الإنتاج (Nginx يمرر العنوان الحقيقي)
        return $this->withServerVariables(['REMOTE_ADDR' => '172.18.0.1'])
            ->withHeader('X-Forwarded-For', $ip)
            ->get('/up');
    }

    public function test_blocked_ip_and_ranges_get_403(): void
    {
        $this->visit('35.209.96.72')->assertForbidden();
        $this->visit('47.79.13.250')->assertForbidden();
        $this->visit('47.82.11.47')->assertForbidden();
    }

    public function test_other_visitors_pass(): void
    {
        $this->visit('66.249.66.41')->assertOk();   // Googlebot
        $this->visit('35.209.96.73')->assertOk();
        $this->visit('47.80.1.1')->assertOk();
    }

    public function test_extra_ips_from_config(): void
    {
        config(['services.blocked_clients' => ['203.0.113.0/24']]);

        $this->visit('203.0.113.9')->assertForbidden();
        $this->visit('35.209.96.72')->assertOk();
    }
}
