@php
    $seoTitleInput = old('meta_title', $property?->meta_title);
    $seoDescriptionInput = old('meta_description', $property?->meta_description);
@endphp

<fieldset class="mt-6 rounded-lg border border-gray-200 p-4 md:p-5">
    <legend class="px-2 font-semibold text-gray-900">Search and social previews</legend>
    <p class="mb-4 text-sm text-gray-600">Leave these fields blank to use the property's name, location and description. The primary photo appears in the social preview.</p>

    <div>
        <label for="meta_title" class="mb-2 block text-sm font-medium">SEO title</label>
        <input id="meta_title" name="meta_title" type="text" maxlength="70" aria-describedby="meta_title_help"
            value="{{ is_string($seoTitleInput) ? $seoTitleInput : '' }}"
            class="w-full rounded border px-3 py-2">
        <p id="meta_title_help" class="mt-1 text-sm text-gray-500">Up to 70 characters. Include the property name and location.</p>
        @error('meta_title')
            <p class="mt-1 text-sm text-red-700" role="alert">{{ $message }}</p>
        @enderror
    </div>

    <div class="mt-4">
        <label for="meta_description" class="mb-2 block text-sm font-medium">SEO meta description</label>
        <textarea id="meta_description" name="meta_description" rows="3" maxlength="160" aria-describedby="meta_description_help"
            class="w-full rounded border px-3 py-2">{{ is_string($seoDescriptionInput) ? $seoDescriptionInput : '' }}</textarea>
        <p id="meta_description_help" class="mt-1 text-sm text-gray-500">Up to 160 characters. Describe what makes this stay distinctive.</p>
        @error('meta_description')
            <p class="mt-1 text-sm text-red-700" role="alert">{{ $message }}</p>
        @enderror
    </div>
</fieldset>
