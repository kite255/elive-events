<?php

namespace App\Http\Controllers;

use App\Models\Attendee;
use App\Models\User;
use App\Services\BadgeGenerationService;
use App\Services\BadgePrintLayout;
use App\Services\BadgePrintDimensions;
use Illuminate\Http\Request;
use Illuminate\View\View;

class BadgePrintController extends Controller
{
    public function __invoke(Request $request, BadgeGenerationService $badgeGenerationService): View
    {
        $user = $request->user();
        abort_unless($user instanceof User && ! $user->is_gate_staff, 403);

        $rawIds = (string) $request->query('ids');
        abort_unless(strlen($rawIds) <= 2200 && preg_match('/\A[1-9][0-9]*(,[1-9][0-9]*){0,99}\z/', $rawIds), 422, 'Select between 1 and 100 valid attendees.');
        $ids = collect(explode(',', $rawIds))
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

        $orientation = $request->query('orientation', 'portrait');
        abort_unless(in_array($orientation, ['portrait', 'landscape'], true), 422);
        $landscape = $orientation === 'landscape';
        $guides = $request->boolean('guides', true);
        $unknown = [];
        $badges = [];

        foreach ($attendees as $attendee) {
            $dimensions = app(BadgePrintDimensions::class)->resolve($attendee);
            if ($dimensions === null) {
                $unknown[] = $attendee;
                continue;
            }
            $width = $dimensions['width'];
            $height = $dimensions['height'];
            $url = $attendee->badgePngUrl();
            abort_unless(filled($url), 422, 'A selected badge PNG is unavailable.');
            $badges[] = ['width' => (float) $width, 'height' => (float) $height, 'url' => $url, 'name' => $attendee->full_name];
        }

        $layoutError = null;
        try {
            $sheets = app(BadgePrintLayout::class)->sheets($badges, $landscape);
        } catch (\InvalidArgumentException $exception) {
            $sheets = [];
            $layoutError = $exception->getMessage();
        }

        return view('badges.print', compact('attendees', 'sheets', 'unknown', 'orientation', 'landscape', 'guides', 'layoutError'));
    }
}