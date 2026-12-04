@php($code = old('unit_code', $property?->unit_code))
<div>
    <label for="unit_code" class="mb-2 block text-sm font-medium">Unit code</label>
    <input id="unit_code" name="unit_code" type="text" value="{{ is_string($code) ? $code : '' }}"
        maxlength="40" pattern="[A-Za-z0-9][A-Za-z0-9\-]*" placeholder="DH-2BR-01" autocapitalize="characters" spellcheck="false"
        aria-describedby="unit-code-help" class="w-full rounded border px-3 py-2">
    <p id="unit-code-help" class="mt-1 text-sm text-gray-600">
        Use a unique code with letters, numbers and hyphens. {{ $property ? 'Leave blank to keep the current code.' : 'Leave blank to assign one automatically.' }}
    </p>
    @error('unit_code')
        <p class="mt-1 text-sm text-red-700" role="alert">{{ $message }}</p>
    @enderror
</div>
