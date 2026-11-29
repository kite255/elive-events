<?php

namespace App\Http\Controllers;

use App\Models\Attendee;
use App\Models\User;
use App\Services\BadgeGenerationService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class BadgePrintController extends Controller
{
    public function __invoke(Request $request, BadgeGenerationService $badgeGenerationService): View
    {
        $user = $request->user();
        abort_unless($user instanceof User && ! $user->is_gate_staff, 403);

        $ids = collect(explode(',', (string) $request->query('ids')))
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();

        if ($request->boolean('ready_only')) {
            abort_unless($ids->isNotEmpty() && $ids->count() <= 100 && $request->integer('event_id') > 0, 422);
        }

        $attendees = Attendee::query()
            ->with(['event', 'category', 'badgeType'])
            ->whereIn('id', $ids)
            ->orderBy('full_name')
            ->get();

        if ($request->boolean('ready_only')) {
            abort_unless($attendees->every(fn (Attendee $attendee) => (int) $attendee->event_id === $request->integer('event_id')), 403);
        }

        // Authorize the entire batch before generating any badge.
        abort_unless($attendees->count() === $ids->count() && $attendees->every(
            fn (Attendee $attendee): bool => $attendee->event?->canManageBadgesBy($user) === true
        ), 403);

        abort_unless($attendees->every(fn (Attendee $attendee): bool =>
            app(\App\Services\RegistrationCommunicationEligibility::class)->allows($attendee)), 422,
            'All attendees must be eligible before printing badges.');

        if ($request->boolean('ready_only')) {
            abort_unless($attendees->every(fn (Attendee $attendee) => $attendee->badgeSvgExists() && filled($attendee->badgeUrl())), 422, 'All selected badge files must be available.');
        }

        foreach ($attendees as $attendee) {
            if (! $attendee->badgeSvgExists() && ! $request->boolean('ready_only')) {
                $badgeGenerationService->generateForAttendee($attendee);
                $attendee->refresh();
            }
            abort_unless($attendee->badgeSvgExists(), 422, 'Badge file is unavailable.');
        }

        return view('badges.print', [
            'attendees' => $attendees,
        ]);
    }
}