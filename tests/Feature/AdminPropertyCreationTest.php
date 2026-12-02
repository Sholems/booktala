<?php

namespace Tests\Feature;

use App\Models\Property;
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
            'meta_title' => str_repeat('x', 71),
            'meta_description' => str_repeat('x', 161),
        ]))->assertRedirect($form)
            ->assertSessionHasErrors(['short_description', 'address', 'meta_title', 'meta_description'])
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

    public function test_admin_can_set_update_and_clear_property_seo_fields(): void
    {
        $this->signInAsAdmin();
        $this->get(route('admin.properties.create'))->assertOk()->assertSee('SEO meta description');

        $this->post(route('admin.properties.store'), $this->propertyData() + [
            'meta_title' => 'Lekki furnished apartment',
            'meta_description' => 'A private stay near Admiralty Way.',
        ])->assertRedirect(route('admin.properties.index'))->assertSessionHasNoErrors();

        $property = Property::firstOrFail();
        $this->assertSame('Lekki furnished apartment', $property->meta_title);
        $this->assertSame('A private stay near Admiralty Way.', $property->meta_description);
        $this->get(route('admin.properties.edit', $property))->assertOk()->assertSee($property->meta_description);
        $update = $this->propertyData() + ['slug' => $property->slug, 'status' => 'active', 'is_featured' => false];

        $this->put(route('admin.properties.update', $property), $update + [
            'meta_title' => 'Lekki Apartment | BookTala',
            'meta_description' => '',
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('properties', [
            'id' => $property->id,
            'meta_title' => 'Lekki Apartment | BookTala',
            'meta_description' => null,
        ]);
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
