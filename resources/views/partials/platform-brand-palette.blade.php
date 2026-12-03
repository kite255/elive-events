<style>
    :root {
        @foreach (['primary', 'secondary', 'accent'] as $role)
            @php($color = config('brand.colors.'.$role))
            @if (is_string($color) && preg_match('/\A#[0-9a-fA-F]{6}\z/', $color))
                --elive-brand-{{ $role }}: {{ $color }};
            @endif
        @endforeach
    }
</style>
