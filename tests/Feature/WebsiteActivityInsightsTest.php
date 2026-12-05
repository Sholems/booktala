<?php

namespace Tests\Feature;

use App\Models\Property;
use App\Models\Reservation;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class WebsiteActivityInsightsTest extends TestCase
{
    use RefreshDatabase;

    private function endpoint(string $page = '/', string $route = 'home'): string
    {
        return URL::signedRoute('website.activity.store', ['page' => $page, 'page_route' => $route], absolute: false);
    }

    public function test_bots_link_previews_and_scripts_are_not_counted(): void
    {
        $visit = ['event' => 'view', 'source' => 'direct', 'screen' => 'wide'];

        foreach (['Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)', 'WhatsApp/2.23.20.0', 'facebookexternalhit/1.1', 'curl/8.4.0', 'Mozilla/5.0 HeadlessChrome/120.0', ''] as $agent) {
            $this->withHeader('User-Agent', $agent)->postJson($this->endpoint(), $visit)->assertNoContent();
        }

        $this->assertDatabaseCount('website_activity_daily', 0);
        $this->assertDatabaseCount('website_visitors_daily', 0);

        $this->withHeader('User-Agent', 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) Safari/604.1')
            ->postJson($this->endpoint(), $visit)->assertNoContent();
        $this->assertDatabaseCount('website_activity_daily', 1);
    }

    public function test_campaign_tags_are_tallied_and_credited_with_the_booking(): void
    {
        config(['services.paystack.secret' => 'sk_test_secret']);
        Notification::fake();
        $this->seed(RolePermissionSeeder::class);
        Http::fake(['api.paystack.co/transaction/initialize' => Http::response([
            'status' => true, 'data' => ['authorization_url' => 'https://checkout.paystack.test/abc'],
        ])]);

        $property = Property::create([
            'title' => 'Campaign Apartment', 'description' => 'Nice place', 'address' => '1 Test Street',
            'city' => 'Lagos', 'state' => 'Lagos', 'price_per_night' => 10000, 'max_guests' => 4,
            'bedrooms' => 2, 'bathrooms' => 2, 'toilets' => 2, 'status' => 'active',
        ]);

        $tags = ['utm_source' => 'Newsletter', 'utm_medium' => 'email', 'utm_campaign' => 'December Promo!'];
        $this->postJson($this->endpoint(), ['event' => 'view', 'source' => 'direct', 'screen' => 'wide'] + $tags)->assertNoContent();
        $this->postJson($this->endpoint(), ['event' => 'view', 'source' => 'direct', 'screen' => 'wide'] + $tags)->assertNoContent();

        $campaign = ['utm_source' => 'newsletter', 'utm_medium' => 'email', 'utm_campaign' => 'december-promo'];
        $this->assertDatabaseHas('website_campaign_daily', $campaign + ['event' => 'visit', 'total' => 1]);

        $this->postJson('/booking/process', [
            'property_id' => $property->id,
            'check_in' => now()->addDays(5)->toDateString(),
            'check_out' => now()->addDays(7)->toDateString(),
            'guests' => 2,
            'policy_agreement' => true,
            'guest_name' => 'Campaign Guest',
            'guest_email' => 'campaign.guest@example.com',
            'guest_phone' => '0800',
            'guest_password' => 'secret123',
        ])->assertOk()->assertJson(['success' => true]);

        $this->assertDatabaseHas('website_campaign_daily', $campaign + ['event' => 'booking', 'total' => 1]);
    }

    public function test_dashboard_shows_visitors_funnel_and_campaigns_and_exports_csv(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $admin = User::factory()->create();
        $admin->assignRole('super_admin');

        $today = today()->toDateString();
        DB::table('website_visitors_daily')->insert(['day' => $today, 'visitors' => 40]);
        DB::table('website_activity_daily')->insert([
            ['day' => $today, 'page' => '/', 'event' => 'view', 'source' => 'search', 'screen' => 'compact', 'total' => 50],
            ['day' => $today, 'page' => '/booking/sea-view', 'event' => 'view', 'source' => 'internal', 'screen' => 'compact', 'total' => 6],
        ]);
        DB::table('website_campaign_daily')->insert(['day' => $today, 'utm_source' => 'newsletter', 'utm_medium' => 'email', 'utm_campaign' => 'december-promo', 'event' => 'visit', 'total' => 12]);

        $guest = User::factory()->create();
        $property = Property::create([
            'title' => 'Funnel Apartment', 'description' => 'Nice place', 'address' => '1 Test Street',
            'city' => 'Lagos', 'state' => 'Lagos', 'price_per_night' => 10000, 'max_guests' => 4,
            'bedrooms' => 2, 'bathrooms' => 2, 'toilets' => 2, 'status' => 'active',
        ]);
        foreach ([['public', 'paid'], ['public', 'pending'], ['walk_in', 'paid']] as $i => [$source, $payment]) {
            Reservation::create([
                'booking_ref' => 'BT-FUNNEL-'.$i, 'user_id' => $guest->id, 'property_id' => $property->id,
                'booking_source' => $source, 'check_in' => now()->addDays(10 + $i * 3)->toDateString(),
                'check_out' => now()->addDays(11 + $i * 3)->toDateString(), 'nights' => 1, 'guests' => 1,
                'subtotal' => 10000, 'total_amount' => 10000, 'payment_status' => $payment, 'booking_status' => 'confirmed',
            ]);
        }

        $this->actingAs($admin)->get(route('admin.website-activity.index', ['days' => 7]))
            ->assertOk()
            ->assertViewHas('visitors', 40)
            ->assertViewHas('funnel', ['Visitors' => 40, 'Reached checkout' => 6, 'Booked online' => 2, 'Paid (full or deposit)' => 1])
            ->assertViewHas('conversionRate', 2.5)
            ->assertSee('december-promo')
            ->assertSee('Export CSV');

        $csv = $this->actingAs($admin)->get(route('admin.website-activity.export', ['days' => 7]))->assertOk()->streamedContent();
        $this->assertStringContainsString('day,page,event,source,screen,total', $csv);
        $this->assertStringContainsString("{$today},/booking/sea-view,view,internal,compact,6", $csv);
    }

    public function test_prune_deletes_counts_older_than_the_retention_period(): void
    {
        DB::table('website_activity_daily')->insert([
            ['day' => today()->subDays(800)->toDateString(), 'page' => '/', 'event' => 'view', 'source' => 'direct', 'screen' => 'wide', 'total' => 3],
            ['day' => today()->subDays(10)->toDateString(), 'page' => '/', 'event' => 'view', 'source' => 'direct', 'screen' => 'wide', 'total' => 5],
        ]);
        DB::table('website_visitors_daily')->insert(['day' => today()->subDays(800)->toDateString(), 'visitors' => 2]);

        $this->artisan('website-activity:prune')->assertSuccessful();

        $this->assertDatabaseCount('website_activity_daily', 1);
        $this->assertDatabaseCount('website_visitors_daily', 0);
    }
}
