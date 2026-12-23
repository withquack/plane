{{-- An invite's own address (Pages/InvitePage), as the drawing's: whose it is, to somebody logged in with another account,
     or that it is over, to anyone. The one it was sent to never sees it, as they are on the staff and at their list. --}}
@use('QuackHost\Livery\Invite')
<x-filament-panels::page>
    <div class="lv-moment">
        <div>
            <div class="lv-moment-words">
                @if ($for)
                    <p class="lv-moment-text">This invite is for {{ $for }}, and you're logged in as {{ $me }}. To take it up, log out, then open the invite again and log in with {{ $for }}.</p>
                    @if ($instead)
                        <p class="lv-moment-also">Rather take it up as {{ $instead }}? Ask {{ $ask }} to invite {{ $me }}.</p>
                    @endif
                    <form method="post" action="{{ filament()->getLogoutUrl() }}">
                        @csrf
                        <button type="submit" class="lv-button">Log out</button>
                    </form>
                @else
                    <p class="lv-moment-text">{{ $from }}'s invite to {{ $server }} has ended: an invite is good for {{ Invite::DAYS }} days, and can be canceled before then. Ask {{ $ask }} to send a new one.</p>
                @endif
            </div>
            @include('livery::picture', ['name' => $for ? 'closed' : 'email'])
        </div>
    </div>
</x-filament-panels::page>
