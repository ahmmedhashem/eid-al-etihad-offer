<?php

namespace Tests\Feature;

use App\Models\Lead;
use App\Models\User;
use App\Support\LandingContent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** The landing page served at alrasikhoon.ae/final-year-offers through a proxy, dashboard on the app's own domain. */
class PublicUrlTest extends TestCase
{
    use RefreshDatabase;

    private const PUBLIC = 'https://alrasikhoon.ae/final-year-offers';

    private const KEY = 'test-proxy-key-123';

    protected function setUp(): void
    {
        parent::setUp();
        config(['landing.public_url' => self::PUBLIC, 'landing.proxy_key' => self::KEY, 'landing.redirect_old' => false]);
    }

    private function viaProxy(array $extra = []): static
    {
        return $this->withHeaders(['X-LP-Proxy-Key' => self::KEY, 'X-LP-Client-IP' => '203.0.113.7', ...$extra]);
    }

    public function test_page_through_the_proxy_uses_the_public_address_everywhere(): void
    {
        $ar = LandingContent::get('ar');
        $ar['project']['image'] = '/storage/uploads/photo-2560w.webp';
        LandingContent::save($ar, 'ar');

        $response = $this->viaProxy()->get('/en?utm_source=fb')->assertOk();

        $response->assertInertia(fn (Assert $page) => $page
            ->where('alternates.ar', self::PUBLIC)
            ->where('alternates.en', self::PUBLIC.'/en')
            ->where('leadsUrl', '/final-year-offers/leads')
            ->where('content.project.image', self::PUBLIC.'/storage/uploads/photo-2560w.webp'));
        $this->assertSame('/final-year-offers/en?utm_source=fb', $response->viewData('page')['url']);

        $html = $response->getContent();
        $this->assertStringContainsString('<link rel="canonical" href="'.self::PUBLIC.'/en">', $html);
        $this->assertStringContainsString('href="'.self::PUBLIC.'/favicon.ico"', $html);
    }

    public function test_arabic_root_through_the_proxy_has_no_trailing_path(): void
    {
        $response = $this->viaProxy()->get('/')->assertOk();
        $this->assertSame('/final-year-offers', $response->viewData('page')['url']);
    }

    public function test_dashboard_and_login_are_not_reachable_through_the_proxy(): void
    {
        $this->viaProxy()->get('/dashboard')->assertNotFound();
        $this->viaProxy()->get('/login')->assertNotFound();
        $this->viaProxy()->get('/sitemap.xml')->assertNotFound();

        URL::forceRootUrl(null);
        $this->flushHeaders()->actingAs(User::factory()->create())->get('/dashboard')->assertOk();
    }

    public function test_leads_through_the_proxy_record_the_visitors_ip(): void
    {
        $this->viaProxy()->post('/leads', ['name' => 'Sara', 'phone' => '+971 50 123 4567'])->assertSessionHas('lead_submitted', true);

        $this->assertSame('203.0.113.7', Lead::sole()->ip);
    }

    public function test_a_wrong_key_is_treated_as_a_normal_visit(): void
    {
        $response = $this->withHeaders(['X-LP-Proxy-Key' => 'nope', 'X-LP-Client-IP' => '203.0.113.7'])->get('/en')->assertOk();
        $this->assertSame('/en', $response->viewData('page')['url']);

        $this->withHeaders(['X-LP-Proxy-Key' => 'nope'])->post('/leads', ['name' => 'Sara', 'phone' => '+971 50 123 4567']);
        $this->assertNotSame('203.0.113.7', Lead::sole()->ip);
    }

    public function test_canonical_and_sitemap_point_to_the_public_address_even_on_the_old_one(): void
    {
        $this->get('/en')->assertOk()->assertSee('<link rel="canonical" href="'.self::PUBLIC.'/en">', false);
        $this->get('/sitemap.xml')->assertOk()->assertSee('<loc>'.self::PUBLIC.'</loc>', false);
    }

    public function test_old_address_redirects_only_when_switched_on(): void
    {
        $this->get('/en')->assertOk();

        config(['landing.redirect_old' => true]);
        $this->get('/en?utm_source=fb&utm_campaign=x')->assertStatus(301)->assertRedirect(self::PUBLIC.'/en?utm_source=fb&utm_campaign=x');
        $this->get('/')->assertStatus(301)->assertRedirect(self::PUBLIC)->assertHeader('Cache-Control', 'no-store, private');

        // The proxy itself, the lead form and the dashboard are never redirected.
        $this->viaProxy()->get('/')->assertOk();
        URL::forceRootUrl(null); // the test client builds request URLs with the app's URL generator
        $this->flushHeaders()->post('/leads', ['name' => 'Sara', 'phone' => '+971 50 123 4567'])->assertSessionHas('lead_submitted', true);
        $this->get('/login')->assertOk();
    }
}
