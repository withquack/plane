{{-- A person's support PINs on their admin page, newest first (SupportPin::history): the one in use hidden, since
     support checks it by typing what they are told, and the ones before it in full, with when and how each ended. --}}
@php
    use QuackHost\Livery\Schedules;
    use QuackHost\Livery\SupportPin;

    $digits = fn (string $pin) => substr($pin, 0, 3) . ' ' . substr($pin, 3);
    $ended = fn ($pin) => match ($pin->ended_by) {
        'check' => 'Checked by ' . ($pin->checked_name ?? $pin->checker?->username ?? 'support') . ', ' . SupportPin::when($pin->ended_at),
        'day' => 'A day old, ' . SupportPin::when($pin->ended_at),
        'misses' => 'Three wrong tries, ' . SupportPin::when($pin->ended_at),
        default => 'In use until ' . SupportPin::when($pin->until()) . ($pin->misses ? ', ' . $pin->misses . ' wrong ' . str('try')->plural($pin->misses) . ' so far' : ''),
    };
@endphp
@if ($pins->isEmpty())
    <p class="lv-count">None yet. Their account menu makes one when they press Show.</p>
@else
    <table class="lv-pins">
        <thead>
            <tr>
                <th scope="col">PIN</th>
                <th scope="col">Made</th>
                <th scope="col">Ended</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($pins as $pin)
                <tr>
                    <td class="lv-pin">{{ $pin->ended_at ? $digits($pin->pin) : '••• •••' }}</td>
                    <td>{{ Schedules::upcoming($pin->created_at) }}</td>
                    <td>{{ $ended($pin) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
@endif
