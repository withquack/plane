{{-- The list of servers while there are none, as the drawing's: what happens next, the button to it, and the plot the
     first one will stand on. Once QuackHost closes there is no next. --}}
<div class="lv-moment">
    <div>
        <div class="lv-moment-words">
            @if ($closing)
                <p class="lv-moment-text">No servers. QuackHost closes on {{ $closing['day']->day() }}, so none can be ordered.</p>
            @else
                <p class="lv-moment-text">No servers yet. One is set up in under two minutes after it is ordered, and stands here when it is ready.</p>
                <a href="https://quack.host/pricing/" class="lv-button">Order a server</a>
            @endif
        </div>
        @include('livery::picture', ['name' => $closing ? 'ended' : 'plot'])
    </div>
</div>
