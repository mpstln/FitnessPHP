<button {{ $attributes->merge(['type' => 'button', 'class' => 'btn btn-gray']) }}>
    {{ $slot }}
</button>
