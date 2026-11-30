@props(['size' => 40])

<div {{ $attributes->merge(['class' => 'a-grad']) }}
    style="width:{{ $size }}px;height:{{ $size }}px;border-radius:{{ round($size * 0.29) }}px;display:grid;place-items:center;flex-shrink:0">
    <i class="fa-solid fa-flask-vial" style="color:#fff;font-size:{{ round($size * 0.42) }}px"></i>
</div>
