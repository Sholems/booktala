<?php

namespace Tests\Feature;

use App\Models\Unit;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class WebsiteActivityTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_listing_tracks_a_fixed_path_and_aggregates_views_and_actions(): void
    {
        $listing = Unit::factory()->create();
        $path = '/apartments/'.$listing->slug;
        $endpoint = URL::signedRoute('website.activity.store', ['page' => $path, 'page_route' => 'properties.show'], absolute: false);

        $this->get($path.'?utm_source=promo&email=guest%40example.test')->assertOk()
            ->assertSee('data-website-activity="'.e($endpoint).'"', false);

        $visit = ['source' => 'social', 'screen' => 'compact'];
        // The same visitor reloading counts once; a second visitor adds one.
        $this->postJson($endpoint, $visit + ['event' => 'view'])->assertNoContent();
        $this->postJson($endpoint, $visit + ['event' => 'view'])->assertNoContent();
        $this->postJson($endpoint, $visit + ['event' => 'share'])->assertNoContent();
        $this->postJson($endpoint, $visit + ['event' => 'share'])->assertNoContent();
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.2'])
            ->postJson($endpoint, $visit + ['event' => 'view'])->assertNoContent();

        $this->assertDatabaseHas('website_activity_daily', ['page' => $path, 'event' => 'view', 'total' => 2] + $visit);
        $this->assertDatabaseHas('website_activity_daily', ['page' => $path, 'event' => 'share', 'total' => 1] + $visit);
        $this->assertDatabaseCount('website_activity_daily', 2);
        $this->assertDatabaseHas('website_visitors_daily', ['day' => today()->toDateString(), 'visitors' => 2]);
    }

    public function test_collector_rejects_unsigned_or_unexpected_events_and_respects_opt_out(): void
    {
        $endpoint = URL::signedRoute('website.activity.store', ['page' => '/', 'page_route' => 'home'], absolute: false);
        $visit = ['source' => 'direct', 'screen' => 'wide'];

        $this->postJson(route('website.activity.store'), $visit + ['event' => 'view'])->assertForbidden();
        $this->postJson($endpoint, $visit + ['event' => 'share'])->assertUnprocessable();
        $this->postJson($endpoint, $visit + ['event' => 'unexpected'])->assertUnprocessable();
        $this->postJson($endpoint, $visit + ['event' => 'view'], ['Sec-GPC' => '1'])->assertNoContent();
        $this->assertDatabaseCount('website_activity_daily', 0);
    }

    public function test_only_report_admins_can_view_website_activity(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $endpoint = URL::signedRoute('website.activity.store', ['page' => '/booking/test-listing', 'page_route' => 'booking.show'], absolute: false);
        $this->postJson($endpoint, ['event' => 'view', 'source' => 'search', 'screen' => 'wide'])->assertNoContent();

        $owner = User::factory()->create();
        $owner->assignRole('owner');
        $this->actingAs($owner)->get(route('admin.website-activity.index'))->assertForbidden();

        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $this->actingAs($admin)->get(route('admin.website-activity.index', ['days' => 7]))
            ->assertOk()
            ->assertViewHas('days', 7)
            ->assertViewHas('checkoutViews', fn ($count) => (int) $count === 1)
            ->assertSee('/booking/test-listing')
            ->assertSee('Most viewed pages');

        $this->actingAs($admin)->get(route('admin.website-activity.index', ['page' => '/']))
            ->assertOk()->assertViewHas('selectedPage', '/')
            ->assertViewHas('pageViews', 0);
    }
}
