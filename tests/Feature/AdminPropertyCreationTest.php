<?php

namespace Tests\Feature;

use App\Models\Property;
use App\Models\Site;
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
        $this->assertStringStartsWith('UNIT-', Property::firstOrFail()->unit_code);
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

    public function test_same_site_units_can_share_a_title_but_have_distinct_codes_and_links(): void
    {
        $this->signInAsAdmin();
        $site = Site::create(['name' => 'Deborah Haven', 'address' => '1 Test Street', 'city' => 'Lekki', 'state' => 'Lagos']);
        $list = route('admin.properties.index');
        $data = $this->propertyData() + ['site_id' => $site->id];

        foreach (['DH-2BR-01', 'DH-2BR-02', 'DH-ST-01', 'DH-ST-02'] as $code) {
            $this->post(route('admin.properties.store'), $data + ['unit_code' => strtolower($code)])
                ->assertRedirect($list)->assertSessionHasNoErrors();
        }

        $units = Property::where('site_id', $site->id)->get();
        $this->assertCount(4, $units);
        $this->assertCount(4, $units->pluck('slug')->unique());
        $this->assertDatabaseCount('sites', 1);

        $this->post(route('admin.properties.store'), $data + ['unit_code' => 'dh-st-01'])
            ->assertSessionHasErrors('unit_code');
        $this->assertDatabaseCount('properties', 4);

        $studio = $units->firstWhere('unit_code', 'DH-ST-02');
        $slug = $studio->slug;
        $this->get(route('properties.show', $slug))->assertOk()->assertSee('Unit DH-ST-02');
        $this->get(route('admin.properties.index', ['search' => 'dh-st-02']))->assertOk()
            ->assertSee('DH-ST-02')->assertDontSee('DH-ST-01');
        $this->get(route('frontdesk.reservations.create'))->assertOk()
            ->assertSee('DH-ST-02 — Lekki Apartment — Deborah Haven');

        $update = $data + ['slug' => $slug, 'status' => 'active', 'is_featured' => false];
        $this->put(route('admin.properties.update', $studio), $update + ['unit_code' => 'DH-ST-01'])
            ->assertSessionHasErrors('unit_code');
        $this->put(route('admin.properties.update', $studio), $update + ['unit_code' => ''])
            ->assertSessionHasNoErrors();
        $this->assertSame('DH-ST-02', $studio->fresh()->unit_code);
        $this->put(route('admin.properties.update', $studio), $update + ['unit_code' => 'dh-st-03'])
            ->assertSessionHasNoErrors();
        $this->assertDatabaseHas('properties', ['id' => $studio->id, 'unit_code' => 'DH-ST-03', 'slug' => $slug]);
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
