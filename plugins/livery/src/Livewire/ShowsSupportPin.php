<?php

namespace QuackHost\Livery\Livewire;

use Filament\Facades\Filament;
use Illuminate\Support\Facades\Log;
use Livewire\Attributes\Locked;
use QuackHost\Livery\Power;
use QuackHost\Livery\ProviderPins;
use QuackHost\Livery\SupportPin;
use Throwable;

/**
 * The account menu's support PIN (views/filament-panels/components/user-menu), for the parts that draw the menu: Show
 * makes one if the account has none in use and writes it there, with when it ends, and Hide takes it away again.
 */
trait ShowsSupportPin
{
    #[Locked]
    public ?string $supportPin = null;

    #[Locked]
    public string $supportPinEnds = '';

    /** Why Show showed none, when the account provider that keeps the PIN doesn't answer. */
    #[Locked]
    public string $supportPinSilent = '';

    public function showSupportPin(): void
    {
        $this->supportPinSilent = '';
        if ($this->supportPin !== null) {
            $this->supportPin = null;

            return;
        }

        try {
            $pin = SupportPin::current(Filament::auth()->user());
        } catch (Throwable $e) {
            Log::warning('livery: no support PIN to show: ' . $e->getMessage());
            $this->supportPinSilent = 'No answer from ' . ProviderPins::host() . ' yet. Try again.';

            return;
        }
        $this->supportPin = $pin->pin;
        $this->supportPinEnds = Power::when($pin->created_at->copy()->addDay(), 'today at ');
    }
}
