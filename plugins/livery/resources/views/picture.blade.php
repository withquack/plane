{{-- A picture drawn into public/art/ by QuackPlane's build (they are QuackHost's, not kept here), on a tone, as land's
     pictures stand, or in a place of its own ($class) at a width of its own; without it, nothing. It says nothing the page
     does not, so it has no words for screen readers. It is a file of its own, not drawn into the page, because it answers
     #night with itself by moonlight (night.blade.php). --}}
@php($file = public_path("art/$name.svg"))
@if (is_file($file))
    @php($size = preg_match('/ width="([\d.]+)" height="([\d.]+)"/', (string) file_get_contents($file, length: 500), $found) ? [$found[1], $found[2]] : null)
    @php($size = $size && isset($width) ? [$width, round($width / $size[0] * $size[1])] : $size)
    <div class="{{ $class ?? 'lv-picture' }}"><img src="{{ asset("art/$name.svg") }}?v={{ substr(md5_file($file), 0, 8) }}" alt="" @if ($size) width="{{ $size[0] }}" height="{{ $size[1] }}" @endif /></div>
@endif
