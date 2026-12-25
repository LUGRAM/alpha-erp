@props(['value'])

<label {{ $attributes->merge(['class' => 'block text-xs text-encre-discrete']) }}>
    {{ $value ?? $slot }}
</label>
