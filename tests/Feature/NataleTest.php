<?php

namespace Tests\Feature;

use App\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use M35\HubSitebuilder\Models\GeneratedSite;
use Tests\TestCase;

class NataleTest extends TestCase
{
    use RefreshDatabase;

    public function test_christmas_shows_only_in_season_and_never_on_client_sites(): void
    {
        $tenant = Tenant::create(['name' => 'Salone', 'slug' => 'salone', 'type' => 'azienda', 'plan' => 'demo', 'guest_verified_at' => now()]);
        GeneratedSite::create(['tenant_id' => $tenant->id, 'status' => 'published', 'published_at' => now(), 'answers' => ['tagline' => 'Ciao', 'services' => ['Taglio']]]);

        foreach (['2026-11-30 22:59' => false, '2026-11-30 23:01' => true, '2027-01-06 12:00' => true, '2027-01-07 12:00' => false] as $utc => $on) {
            $this->travelTo(\Illuminate\Support\Carbon::parse($utc, 'UTC'));
            $html = $this->get(route('pricing.show'))->assertOk()->getContent();
            $this->assertSame($on, str_contains($html, 'nt-lights'), $utc);
            $this->get(route('site.public.show', $tenant))->assertOk()->assertDontSee('nt-lights', false);
        }

        $this->travelTo('2026-12-10 12:00');
        config(['hub.natale' => false]);
        $this->get(route('pricing.show'))->assertDontSee('nt-lights', false);
    }
}
