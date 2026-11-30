@props(['messages'])

@if ($messages)
    <ul {{ $attributes->merge(['class' => 'f-error']) }}>
        @foreach ((array) $messages as $message)
            <li><i class="fa-solid fa-circle-exclamation" style="font-size:10px;margin-right:4px"></i>{{ $message }}</li>
        @endforeach
    </ul>
@endif
