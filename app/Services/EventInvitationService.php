<?php

namespace App\Services;

use App\Models\AttendeeCategory;
use App\Models\Event;
use App\Models\EventInvitation;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class EventInvitationService
{
    /** Return the plaintext token once. Never persist it or log it. */
    public function issue(Event $event, User $actor, array $details): array
    {
        abort_unless($event->canBeManagedBy($actor), 403);

        $data = Validator::make($details, [
            'category_id' => ['required', 'integer'],
            'full_name' => ['required', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255', 'required_without:phone'],
            'phone' => ['nullable', 'string', 'max:40', 'required_without:email'],
            'expires_at' => ['required', 'date', 'after:now'],
        ])->validate();

        return DB::transaction(function () use ($event, $actor, $data): array {
            $locked = Event::query()->lockForUpdate()->findOrFail($event->getKey());
            abort_unless($locked->canBeManagedBy($actor), 403);

            $category = AttendeeCategory::query()
                ->where('event_id', $locked->getKey())
                ->where('is_active', true)
                ->lockForUpdate()
                ->find($data['category_id']);

            if (! $category) {
                throw ValidationException::withMessages(['category_id' => 'Choose an active participant type for this event.']);
            }

            $locked->setRelation('paymentSetting', $locked->paymentSetting()->lockForUpdate()->first());
            $quote = app(RegistrationPricingService::class)->quote($locked, $category);

            $token = bin2hex(random_bytes(32));
            $invitation = new EventInvitation;
            $invitation->forceFill([
                'event_id' => $locked->getKey(),
                'attendee_category_id' => $category->getKey(),
                'created_by' => $actor->getKey(),
                'full_name' => trim($data['full_name']),
                'email' => $data['email'] ?? null,
                'phone' => $data['phone'] ?? null,
                'token_hash' => hash('sha256', $token),
                'expires_at' => $data['expires_at'],
                'registration_fee_snapshot' => $quote['amount'],
                'registration_currency_snapshot' => $quote['currency'],
                'registration_price_locked_at' => now(),
            ])->save();

            return ['invitation' => $invitation, 'token' => $token];
        });
    }

    public function revoke(Event $event, User $actor, int $invitationId): void
    {
        abort_unless($event->canBeManagedBy($actor), 403);

        DB::transaction(function () use ($event, $actor, $invitationId): void {
            $locked = Event::query()->lockForUpdate()->findOrFail($event->getKey());
            abort_unless($locked->canBeManagedBy($actor), 403);

            $invitation = EventInvitation::query()->where('event_id', $locked->getKey())
                ->lockForUpdate()->findOrFail($invitationId);

            if (! $invitation->isPending()) {
                throw ValidationException::withMessages(['invitation' => 'Only pending invitations can be revoked.']);
            }

            $invitation->forceFill(['revoked_at' => now()])->save();
        });
    }

    /** Read-only lookup, not authorization to register or accept an invitation. */
    public function findPending(Event $event, string $token): ?EventInvitation
    {
        if (! preg_match('/\A[a-f0-9]{64}\z/', $token)) {
            return null;
        }

        $invitation = EventInvitation::query()
            ->where('event_id', $event->getKey())
            ->where('token_hash', hash('sha256', $token))
            ->whereHas('category', fn ($query) => $query->where('event_id', $event->getKey())->where('is_active', true))
            ->first();

        return $invitation?->isPending() ? $invitation : null;
    }
}
