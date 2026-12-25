@props(['disabled' => false])

<input @disabled($disabled) {{ $attributes->merge(['class' => 'h-11 rounded-lg border-bordure-champ px-3 text-sm focus:border-accent focus:ring-accent']) }}>
