<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\PropertyBulkActionRequest;
use App\Http\Requests\Admin\PropertyStoreRequest;
use App\Http\Requests\Admin\PropertyUpdateRequest;
use App\Models\Amenity;
use App\Models\Owner;
use App\Models\Property;
use App\Models\PropertyImage;
use App\Models\Site;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PropertyController extends Controller
{
    private const DELETE_BLOCKED_MESSAGE = 'This selection has linked records. Set the property inactive to hide it from booking while keeping its history.';

    public function index(Request $request)
    {
        $query = Property::with(['images', 'amenities', 'site']);

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('title', 'like', "%{$search}%")
                    ->orWhereLike('unit_code', "%{$search}%")
                    ->orWhere('city', 'like', "%{$search}%")
                    ->orWhere('state', 'like', "%{$search}%")
                    ->orWhere('address', 'like', "%{$search}%");
            });
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('featured')) {
            $query->where('is_featured', $request->featured);
        }

        $properties = $query->latest()->paginate(20)->appends($request->query());

        return view('admin.properties.index', compact('properties'));
    }

    public function create()
    {
        $amenities = Amenity::all()->groupBy('category');

        return view('admin.properties.create', compact('amenities') + $this->ownershipOptions());
    }

    public function store(PropertyStoreRequest $request)
    {
        $validated = $request->validated();

        $slug = rtrim(substr(Str::slug($validated['title']), 0, 145), '-') ?: 'apartment';
        $validated['slug'] = isset($validated['unit_code']) ? $slug.'-'.Str::lower($validated['unit_code']) : $slug;
        $validated['created_by'] = auth()->check() ? auth()->user()->id : 1;
        $validated['is_featured'] = $request->boolean('is_featured');
        $validated['status'] = $validated['status'] ?? 'active';

        try {
            $property = DB::transaction(fn () => Property::create($validated));
        } catch (UniqueConstraintViolationException $exception) {
            $this->throwPropertyCodeConflict($exception);
        }

        if ($request->amenities) {
            $property->amenities()->attach($request->amenities);
        }

        if ($request->hasFile('images')) {
            foreach ($request->file('images') as $index => $image) {
                $path = $image->store('property-images', 'public');
                PropertyImage::create([
                    'property_id' => $property->id,
                    'image_path' => $path,
                    'is_primary' => $index === 0,
                    'sort_order' => $index,
                ]);
            }
        }

        return redirect()->route('admin.properties.index')->with('success', 'Property created');
    }

    public function show(Property $property)
    {
        $property->load(['images', 'amenities', 'site']);

        return view('admin.properties.show', compact('property'));
    }

    public function edit(Property $property)
    {
        $amenities = Amenity::all()->groupBy('category');
        $property->load(['images', 'amenities']);

        return view('admin.properties.edit', compact('property', 'amenities') + $this->ownershipOptions());
    }

    public function update(PropertyUpdateRequest $request, Property $property)
    {
        $validated = $request->validated();

        if ($request->slug !== $property->slug) {
            $validated['slug'] = Str::slug($request->slug);
        }
        $validated['is_featured'] = $request->boolean('is_featured');

        // Keep the current identity and ownership when optional fields are left blank.
        $validated = array_filter($validated, fn ($v, $k) => ! in_array($k, ['unit_code', 'owner_id', 'site_id'], true) || $v !== null, ARRAY_FILTER_USE_BOTH);
        try {
            $property->update($validated);
        } catch (UniqueConstraintViolationException $exception) {
            $this->throwPropertyCodeConflict($exception);
        }

        $property->amenities()->sync($request->input('amenities', []));

        if ($request->hasFile('images')) {
            foreach ($request->file('images') as $index => $image) {
                $path = $image->store('property-images', 'public');
                PropertyImage::create([
                    'property_id' => $property->id,
                    'image_path' => $path,
                    'is_primary' => false,
                    'sort_order' => $property->images->count() + $index,
                ]);
            }
        }

        if ($request->has('delete_images')) {
            PropertyImage::whereIn('id', $request->delete_images)->delete();
        }

        if ($request->has('primary_image')) {
            $property->images()->update(['is_primary' => false]);
            PropertyImage::where('id', $request->primary_image)->update(['is_primary' => true]);
        }

        return back()->with('success', 'Property updated');
    }

    public function destroy(Property $property)
    {
        $response = redirect()->route('admin.properties.index');

        return $this->deleteProperties([$property->id])
            ? $response->with('success', 'Property deleted')
            : $response->with('error', self::DELETE_BLOCKED_MESSAGE);
    }

    public function updateStatus(Request $request, Property $property)
    {
        $property->update($request->validate([
            'status' => 'required|in:active,inactive,maintenance',
        ]));

        return back()->with('success', 'Status updated');
    }

    public function toggleFeatured(Property $property)
    {
        $property->update(['is_featured' => ! $property->is_featured]);

        return back()->with('success', 'Featured status updated');
    }

    public function bulkAction(PropertyBulkActionRequest $request)
    {
        ['property_ids' => $ids, 'action' => $action] = $request->validated();

        switch ($action) {
            case 'active':
                Property::whereIn('id', $ids)->update(['status' => 'active']);
                $message = 'Properties set to active';
                break;
            case 'inactive':
                Property::whereIn('id', $ids)->update(['status' => 'inactive']);
                $message = 'Properties set to inactive';
                break;
            case 'featured':
                Property::whereIn('id', $ids)->update(['is_featured' => true]);
                $message = 'Properties marked as featured';
                break;
            case 'delete':
                if (! $this->deleteProperties($ids)) {
                    return back()->with('error', self::DELETE_BLOCKED_MESSAGE);
                }
                $message = 'Properties deleted';
                break;
            default:
                $message = 'Invalid action';
        }

        return back()->with('success', $message);
    }

    private function deleteProperties(array $ids): bool
    {
        try {
            return DB::transaction(function () use ($ids) {
                $properties = Property::whereKey($ids)->orderBy('id')->lockForUpdate()->get();

                // Preserve booking history even where the database would cascade the delete.
                $hasLinkedRecords = Property::whereKey($properties->modelKeys())
                    ->where(fn (Builder $query) => $query->whereHas('reservations')
                        ->orWhereHas('managementAgreements')
                        ->orWhereHas('financeEntries')
                        ->orWhereHas('legacyRooms'))
                    ->exists();

                if ($hasLinkedRecords) {
                    return false;
                }

                $images = PropertyImage::whereIn('property_id', $properties->modelKeys())->get();
                foreach ($properties as $property) {
                    $property->delete();
                }

                DB::afterCommit(fn () => $this->deleteStoredPropertyImages($images));

                return true;
            });
        } catch (QueryException $exception) {
            if (($exception->errorInfo[0] ?? null) === '23503') {
                return false;
            }

            throw $exception;
        }
    }

    /**
     * Delete locally/publicly stored image files when property images are removed.
     *
     * @param  iterable<PropertyImage>  $images
     */
    private function deleteStoredPropertyImages(iterable $images): void
    {
        foreach ($images as $image) {
            $raw = trim((string) $image->getRawOriginal('image_path'));
            if ($raw === '' || Str::startsWith($raw, ['http://', 'https://', '//', 'data:'])) {
                continue;
            }

            foreach (['/storage/', 'storage/', '/media/', 'media/', 'public/'] as $prefix) {
                if (Str::startsWith($raw, $prefix)) {
                    $raw = Str::after($raw, $prefix);
                    break;
                }
            }

            Storage::disk('public')->delete(ltrim($raw, '/'));
        }
    }

    /**
     * Owners and sites for the property form.
     */
    private function throwPropertyCodeConflict(UniqueConstraintViolationException $exception): never
    {
        if ($exception->index === 'properties_unit_code_unique' || $exception->columns === ['unit_code']) {
            throw ValidationException::withMessages(['unit_code' => 'This unit code is already in use.']);
        }

        throw $exception;
    }

    private function ownershipOptions(): array
    {
        return [
            'owners' => Owner::where('is_active', true)->orderByDesc('is_company_owned')->orderBy('name')->get(),
            'sites' => Site::where('is_active', true)->orderBy('name')->get(),
        ];
    }
}
