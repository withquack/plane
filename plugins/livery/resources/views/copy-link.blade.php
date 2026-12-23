{{-- Copy, after the value it copies, as the drawing's: a link that says "Copied" only once it is, until something else is
     pressed, by key too. As wide as its longer word from the first frame, so nothing beside it moves. Where the browser keeps the
     clipboard from the page (plain HTTP away from localhost, or inside a chat app), the value is selected and copied as by hand,
     and where that is shut too, it is left selected for the reader to copy.

     Put it in with @includeIsolated: with @include, an $id of the page's own would be taken for this one's. $text is what it
     copies and $what what that is, for whoever hears the page. Where only the page's own script knows the value, $copies is what
     it reads it from, and the button may say what it copies itself: $says, with a $class and an $id of its own. The value stands
     before the button, or before what the button is in, if it is the first there. --}}
@props(['text' => '', 'what' => '', 'copies' => null, 'says' => 'Copy', 'class' => 'lv-link lv-copy-link', 'id' => null])
<button
    type="button"
    class="{{ $class }}"
    @if ($id) id="{{ $id }}" @endif
    @if ($what) aria-label="Copy {{ $what }}{{ $text === '' ? '' : ", $text" }}" @endif
    x-data="{ copied: false }"
    x-on:click="
        const text = {{ $copies ?? \Illuminate\Support\Js::from($text) }};
        (navigator.clipboard ? navigator.clipboard.writeText(text) : Promise.reject()).then(() => {
            copied = true;
            // Over plain HTTP that is Pelican's stand-in (its app.js), which takes the focus along.
            $el.focus({ preventScroll: true });
        }, () => {
            const put = (event) => {
                event.clipboardData.setData('text/plain', text);
                event.preventDefault();
            };
            const value = $el.previousElementSibling ?? $el.parentElement.previousElementSibling;
            getSelection().selectAllChildren(value.querySelector('.lv-mono') ?? value);
            document.addEventListener('copy', put);
            copied = document.execCommand('copy');
            document.removeEventListener('copy', put);
            if (copied) getSelection().removeAllRanges();
        })
    "
    x-on:click.window="$el.contains($event.target) || (copied = false)"
><span aria-live="polite" x-text="copied ? 'Copied' : @js($says)">{{ $says }}</span></button>
