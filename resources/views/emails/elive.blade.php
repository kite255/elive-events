<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="color-scheme" content="light">
    <meta name="supported-color-schemes" content="light">

    <title>{{ $subject ?? 'eLive Events' }}</title>

    <style>
        /* Mobile email adjustments.
           Critical visual styles are still inline for Gmail compatibility. */
        @media only screen and (max-width: 620px) {
            .email-wrapper {
                padding: 10px 0 !important;
            }

            .email-container {
                width: 100% !important;
                max-width: 100% !important;
                border-radius: 0 !important;
            }

            .email-padding {
                padding-left: 20px !important;
                padding-right: 20px !important;
            }

            .brand-header {
                padding: 20px !important;
            }

            .brand-logo-cell,
            .brand-event-cell {
                display: block !important;
                width: 100% !important;
                text-align: left !important;
            }

            .brand-event-cell {
                padding-top: 16px !important;
            }

            .email-logo {
                width: 135px !important;
                max-width: 135px !important;
            }

            .header-event-name {
                font-size: 17px !important;
                line-height: 1.35 !important;
            }

            .hero-image {
                width: 100% !important;
                max-width: 100% !important;
                height: auto !important;
            }

            .hero-copy {
                padding: 22px 20px 24px !important;
            }

            .hero-title {
                font-size: 34px !important;
                line-height: 1.08 !important;
            }

            .event-title {
                font-size: 24px !important;
            }

            .detail-column {
                display: block !important;
                width: 100% !important;
                box-sizing: border-box !important;
            }

            .main-message {
                padding-top: 28px !important;
            }
        }
    </style>
</head>

<body
    style="
        margin:0;
        padding:0;
        background:#F7F8FC;
        font-family:Arial,Helvetica,sans-serif;
        color:#161943;
        -webkit-text-size-adjust:100%;
        -ms-text-size-adjust:100%;
    "
>

@php
    /*
     * Optional Daily Highlights / campaign hero variables:
     *
     * $heroImageUrl  Absolute public URL to the thumbnail/banner image.
     * $heroTitle     Example: "Day 2 Highlights".
     * $heroDate      Example: "24 August 2026".
     *
     * Using a real <img> instead of CSS background-image is intentional:
     * Gmail mobile is substantially more reliable with normal image tags.
     */
    $resolvedHeroImageUrl = $heroImageUrl ?? null;
    $resolvedHeroTitle = $heroTitle ?? null;
    $resolvedHeroDate = $heroDate ?? null;
    $body = trim((string) ($messageBody ?? ''));
    $label = $emailLabel ?? 'Event Communication';
    $isReminder = preg_match('/\breminders?\b/i', $label.' '.($subject ?? '')) === 1;
    $isThankYouCampaign = (bool) ($thankYouCampaign ?? false);
    $bodyHasGreeting = preg_match('/\A(?:dear|hello|hi|habari)\b[^\r\n]*[,!:]\s*(?:\R|$)/i', $body) === 1;
    $bodyHasSignature = preg_match('/(?:^|\R)\s*(?:the )?elive events(?: team)?[.!]?\s*\z/i', $body) === 1;

    $venue = trim((string) $event?->venue);
    $start = $event?->starts_at;
    $end = $event?->ends_at;
    $multiDay = $start && $end && ! $start->isSameDay($end);
    $contains = fn (array $values): bool => \Illuminate\Support\Str::contains($body, $values, ignoreCase: true);
    $containsDate = fn ($date): bool => $contains([
        $date->format('d M Y'),
        $date->format('j M Y'),
        $date->format('d F Y'),
        $date->format('j F Y'),
    ]);

    $details = [];
    if (! $isThankYouCampaign && $venue !== '' && ! in_array($venue, ['-', '–', '—'], true) && ! $contains([$venue])) {
        $details['Venue'] = $venue;
    }
    if (! $isThankYouCampaign && $start && (! $containsDate($start) || ($multiDay && ! $containsDate($end)))) {
        $details['Date'] = $start->format('d M Y').($multiDay ? ' – '.$end->format('d M Y') : '');
    }
    if (! $isThankYouCampaign && $start && ! $contains([$start->format('h:i A'), $start->format('g:i A'), $start->format('H:i')])) {
        $details['Time'] = $start->format('h:i A');
    }
@endphp

<table
    role="presentation"
    width="100%"
    cellspacing="0"
    cellpadding="0"
    border="0"
    class="email-wrapper"
    style="
        width:100%;
        background:#F7F8FC;
        padding:30px 10px;
        margin:0;
    "
>
    <tr>
        <td align="center">

            <table
                role="presentation"
                width="100%"
                cellspacing="0"
                cellpadding="0"
                border="0"
                class="email-container"
                style="
                    width:100%;
                    max-width:680px;
                    background:#FFFFFF;
                    border-radius:14px;
                    overflow:hidden;
                    box-shadow:0 5px 25px rgba(22,25,67,.08);
                "
            >

                {{-- ========================================================= --}}
                {{-- ELIVE / EVENT HEADER                                      --}}
                {{-- ========================================================= --}}

                <tr>
                    <td
                        class="brand-header"
                        style="
                            padding:20px 28px;
                            background:#FFFFFF;
                        "
                    >
                        <table
                            role="presentation"
                            width="100%"
                            cellspacing="0"
                            cellpadding="0"
                            border="0"
                            style="width:100%;"
                        >
                            <tr>
                                <td
                                    class="brand-logo-cell"
                                    width="35%"
                                    valign="middle"
                                    align="left"
                                    style="width:35%;"
                                >
                                    <img
                                        src="{{ url(config('brand.logo')) }}"
                                        alt="eLive Events"
                                        width="145"
                                        class="email-logo"
                                        style="
                                            width:145px;
                                            max-width:145px;
                                            height:auto;
                                            display:block;
                                            border:0;
                                            outline:none;
                                            text-decoration:none;
                                        "
                                    >
                                </td>

                                @if(filled($resolvedHeroImageUrl) && $event?->name && $event->name !== $resolvedHeroTitle)
                                    <td class="brand-event-cell" width="65%" valign="middle" align="right" style="width:65%;text-align:right;">
                                        <div class="header-event-name" style="font-size:14px;line-height:1.4;font-weight:700;color:#161943;">
                                            {{ $event->name }}
                                        </div>
                                    </td>
                                @endif
                            </tr>
                        </table>
                    </td>
                </tr>


                {{-- ========================================================= --}}
                {{-- OPTIONAL DAILY HIGHLIGHTS HERO                            --}}
                {{-- Real IMG for Gmail mobile compatibility                   --}}
                {{-- ========================================================= --}}

                @if(!empty($resolvedHeroImageUrl))
                    <tr>
                        <td
                            style="
                                padding:0;
                                margin:0;
                                background:#0F3B5D;
                                line-height:0;
                                font-size:0;
                            "
                        >
                            <img
                                src="{{ $resolvedHeroImageUrl }}"
                                alt="{{ $resolvedHeroTitle ?: ($event?->name ?? 'Event highlights') }}"
                                width="680"
                                class="hero-image"
                                style="
                                    display:block;
                                    width:100%;
                                    max-width:680px;
                                    height:auto;
                                    border:0;
                                    outline:none;
                                    text-decoration:none;
                                    margin:0;
                                    padding:0;
                                "
                            >
                        </td>
                    </tr>

                    @if(!empty($resolvedHeroTitle) || !empty($resolvedHeroDate))
                        <tr>
                            <td
                                class="hero-copy"
                                style="
                                    background:#0F3B5D;
                                    padding:22px 30px 26px;
                                    color:#FFFFFF;
                                "
                            >
                                @if(!empty($resolvedHeroTitle))
                                    <div
                                        class="hero-title"
                                        style="
                                            margin:0;
                                            font-size:40px;
                                            line-height:1.08;
                                            font-weight:800;
                                            color:#FFFFFF;
                                        "
                                    >
                                        {{ $resolvedHeroTitle }}
                                    </div>
                                @endif

                                @if(!empty($resolvedHeroDate))
                                    <table
                                        role="presentation"
                                        cellspacing="0"
                                        cellpadding="0"
                                        border="0"
                                        style="margin-top:16px;"
                                    >
                                        <tr>
                                            <td
                                                bgcolor="#FF9800"
                                                style="
                                                    background:#FF9800;
                                                    border-radius:999px;
                                                    padding:7px 14px;
                                                    color:#FFFFFF;
                                                    font-size:12px;
                                                    line-height:1.2;
                                                    font-weight:700;
                                                "
                                            >
                                                {{ $resolvedHeroDate }}
                                            </td>
                                        </tr>
                                    </table>
                                @endif
                            </td>
                        </tr>
                    @endif
                @else
                    {{-- ===================================================== --}}
                    {{-- STANDARD EVENT HERO                                   --}}
                    {{-- ===================================================== --}}

                    <tr>
                        <td
                            align="center"
                            class="email-padding"
                            style="
                                background:#161943;
                                padding:34px 35px;
                                color:#FFFFFF;
                            "
                        >
                            @unless($isReminder)
                                <div
                                    style="
                                        font-size:12px;
                                        line-height:1.4;
                                        text-transform:uppercase;
                                        letter-spacing:2px;
                                        color:#D8DCE6;
                                        margin-bottom:10px;
                                    "
                                >
                                    {{ $label }}
                                </div>
                            @endunless

                            <div
                                class="event-title"
                                style="
                                    font-size:30px;
                                    line-height:1.25;
                                    font-weight:700;
                                    color:#FFFFFF;
                                "
                            >
                                {{ $event?->name ?? 'eLive Events' }}
                            </div>
                        </td>
                    </tr>
                @endif


                {{-- ========================================================= --}}
                {{-- CAMPAIGN POSTER BELOW THE STANDARD EVENT HEADER            --}}
                {{-- ========================================================= --}}
                @if(filled($campaignPosterUrl ?? null))
                    <tr><td style="padding:0;line-height:0;font-size:0;background:#FFFFFF;">
                        <img src="{{ $campaignPosterUrl }}" alt="Event thank-you poster" width="680"
                            style="display:block;width:100%;max-width:680px;height:auto;border:0;outline:none;">
                    </td></tr>
                @endif

                {{-- ========================================================= --}}
                {{-- OPTIONAL ALERT                                            --}}
                {{-- ========================================================= --}}

                @if(!empty($alertTitle) || !empty($alertMessage))
                    <tr>
                        <td
                            class="email-padding"
                            style="padding:30px 45px 0;"
                        >
                            <table
                                role="presentation"
                                width="100%"
                                cellspacing="0"
                                cellpadding="0"
                                border="0"
                                style="
                                    width:100%;
                                    background:#FFF8E8;
                                    border:1px solid #FFD899;
                                    border-radius:10px;
                                "
                            >
                                <tr>
                                    <td style="padding:18px 20px;">
                                        @if(!empty($alertTitle))
                                            <div
                                                style="
                                                    font-size:14px;
                                                    line-height:1.5;
                                                    font-weight:700;
                                                    color:#9A5A00;
                                                    margin-bottom:6px;
                                                "
                                            >
                                                {{ $alertTitle }}
                                            </div>
                                        @endif

                                        @if(!empty($alertMessage))
                                            <div
                                                style="
                                                    font-size:14px;
                                                    line-height:1.65;
                                                    color:#6F4B00;
                                                "
                                            >
                                                {{ $alertMessage }}
                                            </div>
                                        @endif
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>
                @endif


                {{-- ========================================================= --}}
                {{-- MAIN MESSAGE                                              --}}
                {{-- ========================================================= --}}

                <tr>
                    <td
                        class="email-padding main-message"
                        style="
                            padding:34px 45px 24px;
                            font-size:16px;
                            line-height:1.7;
                            color:#161943;
                        "
                    >
                        @if($attendee && ! $bodyHasGreeting)
                            <div
                                style="
                                    font-size:22px;
                                    line-height:1.4;
                                    font-weight:700;
                                    color:#161943;
                                    margin-bottom:18px;
                                "
                            >
                                Hello {{ $attendee->full_name ?? 'Attendee' }},
                            </div>
                        @endif

                        @if(!empty($messageBody))
                            <div
                                style="
                                    margin:0;
                                    color:#475467;
                                    font-size:16px;
                                    line-height:1.75;
                                "
                            >
                                @if(filled($ticketCampaignUrl ?? null))
                                    {!! nl2br(str_replace(
                                        e($ticketCampaignUrl),
                                        '<a href="'.e($ticketCampaignUrl).'">'.e($ticketCampaignUrl).'</a>',
                                        e($messageBody),
                                    )) !!}
                                @else
                                    {!! nl2br(e($messageBody)) !!}
                                @endif
                            </div>
                        @endif
                    </td>
                </tr>


                {{-- ========================================================= --}}
                {{-- EVENT INFORMATION                                         --}}
                {{-- ========================================================= --}}

                @if($details !== [])
                    <tr>
                        <td class="email-padding" style="padding:0 45px 30px;">
                            <table
                                role="presentation"
                                width="100%"
                                cellspacing="0"
                                cellpadding="0"
                                border="0"
                                style="width:100%;background:#F7FAFC;border:1px solid #E6E8EF;border-radius:12px;"
                            >
                                <tr>
                                    @foreach($details as $detailLabel => $value)
                                        <td class="detail-column" valign="top" style="padding:16px 20px;">
                                            <div style="font-size:11px;line-height:1.4;color:#667085;text-transform:uppercase;letter-spacing:.5px;">
                                                {{ $detailLabel }}
                                            </div>
                                            <div style="margin-top:6px;font-size:15px;line-height:1.5;font-weight:700;color:#161943;">
                                                {{ $value }}
                                            </div>
                                        </td>
                                    @endforeach
                                </tr>
                            </table>
                        </td>
                    </tr>
                @endif


                {{-- ========================================================= --}}
                {{-- PRIMARY ACTION                                            --}}
                {{-- ========================================================= --}}

                @if(!empty($actionUrl) && !empty($actionLabel))
                    <tr>
                        <td
                            align="center"
                            class="email-padding"
                            style="padding:5px 45px 36px;"
                        >
                            @if(!empty($actionIntro))
                                <div
                                    style="
                                        margin-bottom:20px;
                                        font-size:15px;
                                        line-height:1.6;
                                        color:#475467;
                                    "
                                >
                                    {{ $actionIntro }}
                                </div>
                            @endif

                            <table
                                role="presentation"
                                cellspacing="0"
                                cellpadding="0"
                                border="0"
                                align="center"
                            >
                                <tr>
                                    <td
                                        align="center"
                                        bgcolor="{{ $actionButtonColor ?? '#007AB2' }}"
                                        style="border-radius:8px;"
                                    >
                                        <a
                                            href="{{ $actionUrl }}"
                                            target="_blank"
                                            style="
                                                display:inline-block;
                                                background:{{ $actionButtonColor ?? '#007AB2' }};
                                                color:#FFFFFF;
                                                text-decoration:none;
                                                font-size:15px;
                                                line-height:1.2;
                                                font-weight:700;
                                                padding:15px 30px;
                                                border-radius:8px;
                                            "
                                        >
                                            @if($actionPlayIcon ?? false)<span style="display:inline-block;background:#FFFFFF;border-radius:50%;width:14px;height:14px;line-height:14px;text-align:center;vertical-align:middle;margin-right:7px;"><span style="display:inline-block;width:0;height:0;border-top:4px solid transparent;border-bottom:4px solid transparent;border-left:6px solid #1DB954;vertical-align:middle;margin-left:2px;"></span></span>@endif{{ $actionLabel }}
                                        </a>
                                    </td>
                                </tr>
                            </table>

                            @if(!empty($actionNote))
                                <div
                                    style="
                                        margin-top:18px;
                                        font-size:13px;
                                        line-height:1.6;
                                        color:#667085;
                                    "
                                >
                                    {{ $actionNote }}
                                </div>
                            @endif

                            <div
                                style="
                                    margin-top:18px;
                                    font-size:11px;
                                    line-height:1.6;
                                    color:#98A2B3;
                                    word-break:break-all;
                                "
                            >
                                If the button does not work, open this link:<br>

                                <a
                                    href="{{ $actionUrl }}"
                                    target="_blank"
                                    style="
                                        color:#007AB2;
                                        text-decoration:none;
                                    "
                                >
                                    {{ $actionUrl }}
                                </a>
                            </div>
                        </td>
                    </tr>
                @endif


                {{-- ========================================================= --}}
                {{-- SIGNATURE                                                 --}}
                {{-- ========================================================= --}}

                @unless($bodyHasSignature || $isThankYouCampaign)
                    <tr>
                        <td
                            class="email-padding"
                            style="
                                padding:8px 45px 36px;
                                font-size:15px;
                                line-height:1.7;
                                color:#475467;
                            "
                        >
                            Thank you,<br>

                            <strong style="color:#161943;">
                                eLive Events
                            </strong>
                        </td>
                    </tr>
                @endunless


                {{-- ========================================================= --}}
                {{-- FOOTER                                                    --}}
                {{-- ========================================================= --}}

                <tr>
                    <td
                        align="center"
                        class="email-padding"
                        style="
                            background:#161943;
                            color:#FFFFFF;
                            padding:20px 18px;
                            font-size:12px;
                            line-height:1.8;
                        "
                    >
                        <strong
                            style="
                                color:#FFFFFF;
                                font-size:14px;
                            "
                        >
                            eLive Events
                        </strong>

                        <br>

                        <span style="color:#D8DCE6;">
                            Smart Events. Seamless Experience.
                        </span>

                        <br>

                        <span style="color:#D8DCE6;line-height:2.2;">
                            <a href="tel:+255745939140" style="color:#FFFFFF;text-decoration:none;white-space:nowrap;">Phone: +255 745 939 140</a>
                            &nbsp;&nbsp;|&nbsp;&nbsp;
                            <a href="mailto:info@elive.co.tz" style="color:#FFFFFF;text-decoration:none;white-space:nowrap;">Email: info@elive.co.tz</a>
                            &nbsp;&nbsp;|&nbsp;&nbsp;
                            <a href="https://events.elive.co.tz" target="_blank" style="color:#FF9800;text-decoration:none;font-weight:700;white-space:nowrap;">Web: events.elive.co.tz</a>
                        </span>
                        <br>
                        <span style="color:#D8DCE6;">
                            © {{ date('Y') }} eLive Events. All rights reserved.
                        </span>
                    </td>
                </tr>

            </table>

        </td>
    </tr>
</table>

</body>
</html>
