{{-- An example, as it is sent or as it comes back, with Copy: it stands as it is copied, and goes on under itself where its line
     is longer than there is room for. --}}
<div class="lv-code">
    <p><span>{{ $says ?? 'An example' }}</span> @includeIsolated('livery::copy-link', ['what' => $what, 'copies' => "\$el.closest('.lv-code').querySelector('pre').textContent"])</p>
    <pre>{{ $code }}</pre>
</div>
