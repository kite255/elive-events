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

    /**
     * Resolve an invitation for registration while holding the event lock.
     * Call only inside the existing attendee registration transaction.
     */
    public function lockForRegistration(Event $event, string $token): EventInvitation
    {
        if (DB::transactionLevel() < 1) {
            throw new \LogicException('Invitation redemption requires a registration transaction.');
        }

        $invitation = preg_match('/\A[a-f0-9]{64}\z/', $token)
            ? EventInvitation::query()
                ->where('event_id', $event->getKey())
                ->where('token_hash', hash('sha256', $token))
                ->lockForUpdate()->first()
            : null;

        if (! $event->isActive() || ! $event->registration_is_open
            || ! $invitation?->isPending()
            || $invitation->registration_fee_snapshot === null
            || $invitation->registration_currency_snapshot === null
            || $invitation->registration_price_locked_at === null) {
            throw ValidationException::withMessages(['invitation' => 'This invitation is no longer available. Please contact the organizer.']);
        }

        $category = AttendeeCategory::query()
            ->where('event_id', $event->getKey())
            ->where('is_active', true)
            ->lockForUpdate()
            ->find($invitation->attendee_category_id);

        if (! $category) {
            throw ValidationException::withMessages(['invitation' => 'The assigned participant type is no longer available.']);
        }

        $invitation->setRelation('category', $category);

        return $invitation;
    }

    /**
     * Complete redemption in the same transaction that creates the attendee.
     * The caller must first enforce all ordinary registration rules.
     */
    public function markAccepted(EventInvitation $invitation, \App\Models\Attendee $attendee): void
    {
        if (DB::transactionLevel() < 1) {
            throw new \LogicException('Invitation redemption requires a registration transaction.');
        }

        $locked = EventInvitation::query()->lockForUpdate()->findOrFail($invitation->getKey());

        if (! $locked->isPending()
            || (int) $locked->event_id !== (int) $attendee->event_id
            || (int) $locked->attendee_category_id !== (int) $attendee->category_id
            || $locked->registration_fee_snapshot === null
            || $locked->registration_currency_snapshot === null
            || $locked->registration_price_locked_at === null
            || $locked->registration_fee_snapshot !== $attendee->registration_fee_snapshot
            || $locked->registration_currency_snapshot !== $attendee->registration_currency_snapshot
            || $attendee->registration_price_locked_at === null
            || ! $attendee->exists) {
            throw ValidationException::withMessages(['invitation' => 'Invitation registration could not be verified.']);
        }

        $locked->forceFill(['accepted_at' => now(), 'attendee_id' => $attendee->getKey()])->save();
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
