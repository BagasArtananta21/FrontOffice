@props(['name', 'label', 'required' => false, 'for' => null])

<div>
    <label @if ($for !== false) for="{{ $name }}" @endif class="mb-2 block text-xl font-medium text-primary">
        {{ $label }}
        @if ($required)
            <span class="text-danger">*</span>
        @endif
    </label>

    {{ $slot }}

    @error($name)
        <p data-display-error class="mt-2 text-lg text-danger">{{ $message }}</p>
    @enderror

    {{-- Errors returned to the fetch submit (displayScreen.errors). --}}
    <p x-show="errors[@js($name)]" x-cloak x-text="errors[@js($name)]?.[0]" class="mt-2 text-lg text-danger"></p>

</div>
