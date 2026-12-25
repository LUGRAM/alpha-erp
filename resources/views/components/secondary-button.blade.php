<button {{ $attributes->merge(['type' => 'button', 'class' => 'inline-flex h-11 items-center justify-center rounded-lg border border-bordure-champ bg-white px-5 text-sm font-semibold text-encre-douce hover:bg-fond focus:outline-none focus-visible:ring-2 focus-visible:ring-accent focus-visible:ring-offset-2 disabled:opacity-60']) }}>
    {{ $slot }}
</button>
