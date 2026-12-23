{{-- The list of servers while there are none, as the drawing's: what happens next, the button to it, and the plot the
     first one will stand on. --}}
<div class="lv-moment">
    <div>
        <div class="lv-moment-words">
            <p class="lv-moment-text">No servers yet. One is set up in under two minutes after it is ordered, and stands here when it is ready.</p>
            <a href="https://quack.host/pricing/" class="lv-button">Order a server</a>
        </div>
        @include('livery::picture', ['name' => 'plot'])
    </div>
</div>
