<?php

namespace Tests\Feature;

use App\Models\GuestProfile;
use App\Models\SystemSetting;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminReportPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_report_ranks_top_guests_by_spend(): void
    {
        $this->seed(RolePermissionSeeder::class);
        SystemSetting::set('hotel_mode', true);

        $admin = User::factory()->create();
        $admin->assignRole('admin');

        foreach (['Modest Spender' => 15000, 'Big Spender' => 980000, 'No Profile' => null] as $name => $spent) {
            $guest = User::factory()->create(['name' => $name]);
            $guest->assignRole('customer');
            if ($spent !== null) {
                GuestProfile::create(['user_id' => $guest->id, 'total_stays' => 2, 'total_nights' => 5, 'total_spent' => $spent]);
            }
        }

        $this->actingAs($admin)->get(route('admin.reports.guests'))
            ->assertOk()
            ->assertSeeInOrder(['Big Spender', 'Modest Spender'])
            ->assertSee('₦980,000');
    }
}
