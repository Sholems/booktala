<?php

namespace Tests\Feature;

use App\Models\Unit;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AdminPropertyActionsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
        $admin = User::factory()->create(['status' => 'active']);
        $admin->assignRole('super_admin');
        $this->actingAs($admin);
    }

    public function test_bulk_checkboxes_and_row_delete_buttons_submit_to_separate_forms(): void
    {
        $units = Unit::factory()->count(2)->create();
        $response = $this->get(route('admin.properties.index'))->assertOk();

        $document = new DOMDocument;
        $document->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($document);
        $bulk = '//form[@id="bulkActionForm"]';

        $this->assertSame(1, $xpath->query($bulk.'/input[@name="_token"]')->length);
        $this->assertSame(0, $xpath->query($bulk.'//input[@name="_method"]')->length);
        $this->assertSame(2, $xpath->query('//input[@name="property_ids[]" and @form="bulkActionForm"]')->length);

        foreach ($units as $unit) {
            $action = route('admin.properties.destroy', $unit);
            $this->assertSame(1, $xpath->query('//form[@action="'.$action.'"]/input[@name="_method" and @value="DELETE"]')->length);
        }
    }

    public function test_bulk_actions_change_and_delete_only_selected_properties(): void
    {
        $selected = Unit::factory()->create();
        $other = Unit::factory()->create();
        $index = route('admin.properties.index');
        $disk = Storage::fake('public');
        $path = 'property-images/selected.jpg';
        $disk->put($path, 'photo');
        $selected->images()->create(['image_path' => $path]);

        foreach (['inactive', 'active', 'featured', 'delete'] as $action) {
            $this->from($index)->post(route('admin.properties.bulk-action'), [
                'property_ids' => [$selected->id],
                'action' => $action,
            ])->assertRedirect($index)->assertSessionHas('success');

            match ($action) {
                'featured' => $this->assertTrue($selected->fresh()->is_featured),
                'delete' => $this->assertModelMissing($selected),
                default => $this->assertSame($action, $selected->fresh()->status),
            };
        }

        $this->assertDatabaseHas('properties', ['id' => $other->id, 'status' => 'active', 'is_featured' => false]);
        $disk->assertMissing($path);
    }

    public function test_admin_can_change_status_in_bulk_and_needs_delete_permission_to_remove_properties(): void
    {
        $admin = User::factory()->create(['status' => 'active']);
        $admin->assignRole('admin');
        $this->actingAs($admin);
        $unit = Unit::factory()->create();
        $index = route('admin.properties.index');
        $bulkAction = route('admin.properties.bulk-action');

        $this->from($index)->post($bulkAction, [
            'property_ids' => [$unit->id],
            'action' => 'inactive',
        ])->assertRedirect($index)->assertSessionHas('success');

        $this->post($bulkAction, [
            'property_ids' => [$unit->id],
            'action' => 'delete',
        ])->assertForbidden();
        $this->delete(route('admin.properties.destroy', $unit))->assertForbidden();
        $this->assertSame('inactive', $unit->fresh()->status);
    }

    public function test_single_and_bulk_delete_preserve_linked_properties_and_photos(): void
    {
        $disk = Storage::fake('public');
        $linked = Unit::factory()->create();
        $other = Unit::factory()->create();
        $linked->managementAgreements()->create([
            'owner_id' => $linked->owner_id,
            'commission_rate' => 10,
            'effective_from' => today(),
        ]);
        $path = 'property-images/linked.jpg';
        $disk->put($path, 'photo');
        $linked->images()->create(['image_path' => $path]);

        $index = route('admin.properties.index');
        $this->delete(route('admin.properties.destroy', $linked))
            ->assertRedirect($index)->assertSessionHas('error');
        $this->from($index)->post(route('admin.properties.bulk-action'), [
            'property_ids' => [$other->id, $linked->id],
            'action' => 'delete',
        ])->assertRedirect($index)->assertSessionHas('error');

        $this->assertModelExists($linked);
        $this->assertModelExists($other);
        $disk->assertExists($path);
    }

    public function test_single_delete_removes_a_property_with_no_linked_records(): void
    {
        $unit = Unit::factory()->create();

        $this->delete(route('admin.properties.destroy', $unit))
            ->assertRedirect(route('admin.properties.index'))->assertSessionHas('success');

        $this->assertModelMissing($unit);
    }

    public function test_invalid_bulk_ids_and_status_return_validation_errors(): void
    {
        $unit = Unit::factory()->create();
        $index = route('admin.properties.index');

        $this->from($index)->post(route('admin.properties.bulk-action'), [
            'property_ids' => ['invalid'],
            'action' => 'inactive',
        ])->assertRedirect($index)->assertSessionHasErrors('property_ids.0');

        $this->from($index)->patch(route('admin.properties.status', $unit), ['status' => 'invalid'])
            ->assertRedirect($index)->assertSessionHasErrors('status');

        $this->assertSame('active', $unit->fresh()->status);
    }
}
