<?php

namespace App\Filament\Resources\Payments\Pages\Concerns;

use App\Filament\Resources\Events\Pages\EventFinanceWorkspace;
use App\Models\Event;
use App\Models\User;
use Livewire\Attributes\Locked;

trait HasPaymentWorkspace
{
    #[Locked]
    public ?int $workspaceEventId = null;

    protected function loadPaymentWorkspace(): void
    {
        if (! request()->query->has('event_id')) {
            return;
        }

        $id = request()->query('event_id');
        abort_unless(is_scalar($id) && ctype_digit((string) $id), 404);
        $this->workspaceEventId = (int) $id;
        $this->paymentWorkspace();
    }

    protected function paymentWorkspace(): ?Event
    {
        if ($this->workspaceEventId === null) {
            return null;
        }

        $user = auth()->user();
        abort_unless($user instanceof User && ! $user->is_gate_staff, 403);

        $event = Event::query()->findOrFail($this->workspaceEventId);
        abort_unless(EventFinanceWorkspace::canViewFinance($event, $user), 403);

        return $event;
    }
}
