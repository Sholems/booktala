<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AdminPropertyCreationTest extends TestCase
{
    use RefreshDatabase;

    public function test_property_creation_returns_field_errors_for_values_that_exceed_database_limits(): void
    {
        $this->signInAsAdmin();
        $form = route('admin.properties.create');
        $longValue = str_repeat('x', 192);

        $this->from($form)->post(route('admin.properties.store'), array_replace($this->propertyData(), [
            'short_description' => $longValue,
            'address' => $longValue,
        ]))->assertRedirect($form)
            ->assertSessionHasErrors(['short_description', 'address'])
            ->assertSessionHasInput('description', $this->propertyData()['description']);

        $this->assertDatabaseCount('properties', 0);
        $this->assertDatabaseCount('sites', 0);

        $this->withCookie(config('session.cookie'), session()->getId())->get($form)->assertOk()
            ->assertSee('The short description field must not be greater than 191 characters.')
            ->assertSee($this->propertyData()['description']);
    }

    public function test_property_creation_accepts_a_summary_at_the_limit_and_saves_the_uploaded_image(): void
    {
        $this->signInAsAdmin();
        $disk = Storage::fake('public');
        $shortDescription = str_repeat('x', 191);
        $image = UploadedFile::fake()->image('living-room.jpg');

        $this->post(route('admin.properties.store'), $this->propertyData() + [
            'short_description' => $shortDescription,
            'images' => [$image],
        ])->assertRedirect(route('admin.properties.index'))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('properties', ['short_description' => $shortDescription]);
        $path = 'property-images/'.$image->hashName();
        $this->assertDatabaseHas('property_images', ['image_path' => $path, 'is_primary' => true]);
        $disk->assertExists($path);
    }

    private function signInAsAdmin(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $admin = User::factory()->create(['status' => 'active']);
        $admin->assignRole('admin');
        $this->actingAs($admin);
    }

    private function propertyData(): array
    {
        return [
            'title' => 'Lekki Apartment',
            'address' => '1 Admiralty Way',
            'city' => 'Lekki',
            'state' => 'Lagos',
            'price_per_night' => 85000,
            'max_guests' => 2,
            'bedrooms' => 1,
            'bathrooms' => 1,
            'toilets' => 1,
            'description' => trim(str_repeat('A furnished apartment in Lekki. ', 10)),
        ];
    }
}
