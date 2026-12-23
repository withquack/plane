{{-- Copy, after the value it copies, as the drawing's: a link that says "Copied" only once it is, until something else is
     pressed, by key too. As wide as its longer word from the first frame, so nothing beside it moves. Where the browser keeps the
     clipboard from the page (plain HTTP away from localhost), the older way copies instead.

     $text is what it copies and $what what that is, for whoever hears the page. Where only the page's own script knows the
     value, $copies is what it reads it from, and the button says what it copies itself: $says, with a look ($class) and a name
     ($id) of its own. --}}
@props(['text' => '', 'what' => '', 'copies' => null, 'says' => 'Copy', 'class' => 'lv-link lv-copy-link', 'id' => null])
<button
    type="button"
    class="{{ $class }}"
    @if ($id) id="{{ $id }}" @endif
    @if ($what) aria-label="Copy {{ $what }}, {{ $text }}" @endif
    x-data="{ copied: false }"
    x-on:click="
        const text = {{ $copies ?? \Illuminate\Support\Js::from($text) }};
        (navigator.clipboard ? navigator.clipboard.writeText(text) : Promise.reject())
            .catch(() => {
                const area = Object.assign(document.createElement('textarea'), { value: text, readOnly: true });
                area.style.position = 'fixed';
                area.style.opacity = '0';
                document.body.append(area);
                area.select();
                document.execCommand('copy');
                area.remove();
            })
            .finally(() => (copied = true))
    "
    x-on:click.window="$el.contains($event.target) || (copied = false)"
><span aria-live="polite" x-text="copied ? 'Copied' : @js($says)">{{ $says }}</span></button>
