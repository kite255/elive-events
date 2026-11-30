<?php

namespace App\Http\Controllers;

use App\Models\Attendee;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class PublicAttendeeController extends Controller
{
    public function show(string $token): View|RedirectResponse
    {
        $attendee = Attendee::query()
            ->where('public_token', $token)
            ->with([
                'event.organization',
                'category',
                'badgeType',
                'qrToken',
                'registrationAnswers',
            ])
            ->firstOrFail();

        $event = $attendee->event;

        // Public registration badges must not be released before required payment.
        if ($event && in_array($attendee->registration_source, ['public', 'public_form', 'public_registration'], true)) {
            if (! app(\App\Services\RegistrationCommunicationEligibility::class)->allows($attendee)) {
                return redirect()->route('public.registration.success', [
                    'event' => $event->slug,
                    'attendee' => $attendee->public_token,
                ]);
            }
        }

        return view('public.attendees.show', [
            'attendee' => $attendee,
            'event' => $event,
            'branding' => $this->branding($event),
        ]);
    }

    public function badge(string $token, \Illuminate\Http\Request $request): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        $attendee = Attendee::query()->where('public_token', $token)->firstOrFail();
        abort_unless(app(\App\Services\RegistrationCommunicationEligibility::class)->allows($attendee), 403);

        $format = $request->query('format', 'preview');
        $path = match ($format) {
            'png' => $attendee->badgePngPath(),
            'pdf' => $attendee->badgePdfPath(),
            'original' => $this->originalBadgePath($attendee),
            'preview' => $attendee->badgePngExists() ? $attendee->badgePngPath() : $attendee->badgeSvgPath(),
            default => abort(404),
        };

        abort_unless($path && str_starts_with($path, 'events/'.$attendee->event_id.'/badges/')
            && ! str_contains($path, '..') && \App\Services\BadgeStorage::exists($path), 404);
        $disk = \App\Services\BadgeStorage::diskFor($path);

        $mime = match (strtolower(pathinfo($path, PATHINFO_EXTENSION))) {
            'png' => 'image/png',
            'svg' => 'image/svg+xml',
            'pdf' => 'application/pdf',
            default => abort(404),
        };

        return $disk->response($path, basename($path), [
            'Content-Type' => $mime,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'; img-src data:; sandbox",
        ]);
    }

    private function originalBadgePath(Attendee $attendee): ?string
    {
        // New badges persist the PNG as badge_path. Recover the SVG master
        // using only the already ownership-validated filename. Keep legacy
        // PNG/PDF-only records downloadable when no SVG exists.
        $primary = $attendee->badgeSvgPath();
        if ($primary === null) {
            return null;
        }

        $svg = 'events/'.$attendee->event_id.'/badges/svg/'.pathinfo($primary, PATHINFO_FILENAME).'.svg';

        if (\App\Services\BadgeStorage::belongsToAttendee($svg, (int) $attendee->event_id, (int) $attendee->id)
            && \App\Services\BadgeStorage::exists($svg)) {
            return $svg;
        }

        return $primary;
    }

    protected function branding($event): array
    {
        $organization = $event?->organization;

        return [
            'logo' => $event?->registration_logo_path ?: $organization?->logo_path,
            'banner' => $event?->registration_banner_image_path,

            'primary_color' => $event?->registration_primary_color
                ?: $organization?->primary_color
                ?: '#161943',

            'background_color' => $event?->registration_background_color
                ?: $organization?->background_color
                ?: '#F8FAFC',

            'button_color' => $event?->registration_button_color
                ?: $organization?->button_color
                ?: '#161943',

            'support_email' => $organization?->support_email ?: $organization?->email,
            'support_phone' => $organization?->support_phone ?: $organization?->phone,
        ];
    }
}