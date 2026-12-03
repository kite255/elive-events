<?php

namespace App\Services;

use App\Models\Attendee;
use App\Models\Event;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class RegistrationCategoryFinancialReport
{
    public static function canView(Event $event, ?User $user): bool
    {
        return $user instanceof User
            && ! $user->is_gate_staff
            && ! $user->isTicketOrganizer()
            && $event->canViewReportsBy($user)
            && ($user->isSuperAdmin() || $user->canManageOrganization((int) $event->organization_id));
    }

    public function rows(Event $event, User $user): array
    {
        abort_unless(static::canView($event, $user), 403);

        // Only frozen registration fees are commitments. Legacy rows without
        // a snapshot are explicitly unknown rather than repriced retroactively.
        $payments = Payment::query()
            ->where('payments.event_id', $event->id)
            ->where('payments.organization_id', $event->organization_id)
            ->whereNotNull('payments.attendee_id')
            ->whereNull('payments.ticket_order_id')
            ->whereNull('payments.ticket_upgrade_id')
            ->whereNull('payments.donation_id')
            ->whereNull('payments.merchandise_order_id')
            ->where('payments.status', Payment::STATUS_COMPLETED)
            ->selectRaw('payments.attendee_id, payments.currency, SUM(payments.amount) AS completed_amount, COUNT(*) AS payment_count')
            ->groupBy('payments.attendee_id', 'payments.currency');

        $rows = [];
        Attendee::query()
            ->where('attendees.event_id', $event->id)
            ->leftJoin('attendee_categories as categories', function ($join) {
                $join->on('categories.id', '=', 'attendees.category_id')
                    ->on('categories.event_id', '=', 'attendees.event_id');
            })
            ->leftJoinSub($payments, 'registration_payments', 'registration_payments.attendee_id', '=', 'attendees.id')
            ->select([
                'attendees.id', 'attendees.category_id', 'attendees.status',
                'attendees.registration_fee_snapshot', 'attendees.registration_currency_snapshot',
                'attendees.registration_price_locked_at',
                'categories.name as category_name',
                'registration_payments.currency as paid_currency',
                'registration_payments.completed_amount', 'registration_payments.payment_count',
            ])
            ->orderBy('attendees.id')
            ->chunk(500, function ($attendees) use (&$rows) {
                foreach ($attendees as $attendee) {
                    $category = $attendee->category_name ?? 'Uncategorized';
                    $categoryId = $attendee->category_id ?? 0;
                    $locked = $attendee->registration_fee_snapshot !== null
                        && $attendee->registration_currency_snapshot !== null
                        && $attendee->registration_price_locked_at !== null;
                    $currency = $locked ? $attendee->registration_currency_snapshot : 'Unknown';
                    $key = $categoryId.'|'.$currency;
                    $this->initialize($rows, $key, $category, $currency);

                    // A payment in another currency is reported separately;
                    // do not subtract or convert it against the frozen fee.
                    $paidCurrency = $attendee->paid_currency;
                    $paidKey = $categoryId.'|'.$paidCurrency;
                    if ($paidCurrency !== null) {
                        $this->initialize($rows, $paidKey, $category, $paidCurrency);
                        $rows[$paidKey]['completed_cents'] += $this->cents($attendee->completed_amount);
                        $rows[$paidKey]['completed_payments'] += (int) $attendee->payment_count;
                    }

                    // Count a participant only once, even with multiple payment currencies.
                    if (isset($rows[$key]['seen'][$attendee->id])) {
                        continue;
                    }
                    $rows[$key]['seen'][$attendee->id] = true;
                    $rows[$key]['registered']++;
                    if (! $locked) {
                        $rows[$key]['unknown_price']++;
                        continue;
                    }
                    if (! in_array($attendee->status, ['registered', 'approved', 'confirmed', 'checked_in'], true)) {
                        continue;
                    }
                    $fee = $this->cents($attendee->registration_fee_snapshot);
                    if ($fee === 0) {
                        $rows[$key]['complimentary']++;
                    } else {
                        $rows[$key]['expected_cents'] += $fee;
                    }
                }
            });

        // Outstanding amounts must be calculated per attendee, not offset by
        // another attendee's overpayment. Use a separate grouped query below.
        $obligations = DB::table('attendees')
            ->where('attendees.event_id', $event->id)
            ->whereIn('attendees.status', ['registered', 'approved', 'confirmed', 'checked_in'])
            ->whereNotNull('attendees.registration_price_locked_at')
            ->whereNotNull('attendees.registration_currency_snapshot')
            ->where('attendees.registration_fee_snapshot', '>', 0)
            ->leftJoinSub($payments, 'p', function ($join) {
                $join->on('p.attendee_id', '=', 'attendees.id')
                    ->on('p.currency', '=', 'attendees.registration_currency_snapshot');
            })
            ->select(['attendees.id', 'attendees.category_id', 'attendees.registration_currency_snapshot', 'attendees.registration_fee_snapshot', 'p.completed_amount'])
            ->orderBy('attendees.id');
        $obligations->chunk(500, function ($attendees) use (&$rows) {
            foreach ($attendees as $attendee) {
                $key = ($attendee->category_id ?? 0).'|'.$attendee->registration_currency_snapshot;
                $remaining = max(0, $this->cents($attendee->registration_fee_snapshot) - $this->cents($attendee->completed_amount ?? '0'));
                $rows[$key]['outstanding_cents'] += $remaining;
                $rows[$key][$remaining > 0 ? 'unpaid' : 'paid']++;
            }
        });

        foreach ($rows as &$row) {
            unset($row['seen']);
        }
        unset($row);
        return array_values($rows);
    }

    private function initialize(array &$rows, string $key, string $category, string $currency): void
    {
        $rows[$key] ??= [
            'category' => $category, 'currency' => $currency,
            'registered' => 0, 'paid' => 0, 'unpaid' => 0,
            'complimentary' => 0, 'unknown_price' => 0,
            'expected_cents' => 0, 'completed_cents' => 0,
            'outstanding_cents' => 0, 'completed_payments' => 0,
            'seen' => [],
        ];
    }

    private function cents(mixed $amount): int
    {
        [$whole, $fraction] = array_pad(explode('.', (string) $amount, 2), 2, '');
        return (int) $whole * 100 + (int) str_pad(substr($fraction, 0, 2), 2, '0');
    }
}
