{{--
    Logo teks aplikasi dari nama di Pengaturan (config app.name). Kata pertama berwarna teks biasa,
    kata berikutnya berwarna aksen, mis. "SIMHIT UM Kendari" → SIMHIT <aksen>UM Kendari</aksen>.
--}}
@php
    $name = trim((string) config('app.name', 'SIMHIT'));
    $words = preg_split('/\s+/u', $name, 2);
    $wordmark = new \Illuminate\Support\HtmlString(e($words[0]).(isset($words[1]) ? ' <span class="a-text">'.e($words[1]).'</span>' : ''));
@endphp
<span {{ $attributes->except('style')->merge(['class' => 'font-display']) }} title="{{ $name }}"
    style="display:block;font-weight:700;line-height:1.15;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;{{ $attributes->get('style') }}">{{ $wordmark }}</span>
