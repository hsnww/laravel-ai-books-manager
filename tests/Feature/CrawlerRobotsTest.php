<?php

namespace Tests\Feature;

use App\Http\Middleware\RecordAppTime;
use Tests\TestCase;

class CrawlerRobotsTest extends TestCase
{
    public function test_production_robots_blocks_training_crawlers_but_not_search_ones(): void
    {
        $this->app['env'] = 'production';

        $body = $this->get('/robots.txt')->assertOk()->getContent();

        foreach (['MirendilBot', 'Reflectionbot', 'GPTBot'] as $bot) {
            $this->assertStringContainsString("User-agent: {$bot}\nDisallow: /\n", $body);
        }
        foreach (['Googlebot', 'bingbot', 'Applebot', 'PerplexityBot', 'OAI-SearchBot'] as $bot) {
            $this->assertStringNotContainsStringIgnoringCase($bot, $body);
        }
        $this->assertStringContainsString("User-agent: *\nDisallow: /admin\n", $body);
    }

    public function test_responses_carry_the_execution_time_for_the_access_log(): void
    {
        $time = $this->get('/robots.txt')->headers->get(RecordAppTime::HEADER);

        $this->assertMatchesRegularExpression('/^\d+\.\d{3}$/', (string) $time);
    }

    public function test_blocked_clients_are_timed_too(): void
    {
        config(['services.blocked_clients' => ['127.0.0.1']]);

        $this->get('/robots.txt')->assertForbidden()->assertHeader(RecordAppTime::HEADER);
    }
}
