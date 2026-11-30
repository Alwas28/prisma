@props(['status'])

@if ($status)
    <div {{ $attributes->merge(['class' => 'alert alert-success']) }}>
        <i class="fa-solid fa-circle-check" style="margin-top:2px"></i>
        <span>{{ $status }}</span>
    </div>
@endif
