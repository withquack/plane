{{-- Copy, after the value it copies, as the drawing's: a link that says "Copied" only once it is, until something else is
     pressed. As wide as its longer word from the first frame, so nothing beside it moves. Where the browser keeps the
     clipboard from the page (plain HTTP away from localhost), the older way copies instead. --}}
<button
    type="button"
    class="lv-link lv-copy-link"
    aria-label="Copy {{ $what }}, {{ $text }}"
    x-data="{ copied: false }"
    x-on:click="
        (navigator.clipboard ? navigator.clipboard.writeText(@js($text)) : Promise.reject())
            .catch(() => {
                const area = Object.assign(document.createElement('textarea'), { value: @js($text), readOnly: true });
                area.style.position = 'fixed';
                area.style.opacity = '0';
                document.body.append(area);
                area.select();
                document.execCommand('copy');
                area.remove();
            })
            .finally(() => (copied = true))
    "
    x-on:pointerdown.window="$el.contains($event.target) || (copied = false)"
><span aria-live="polite" x-text="copied ? 'Copied' : 'Copy'">Copy</span></button>
