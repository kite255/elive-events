<?php

namespace App\Support;

final class CommunicationErrorPresenter
{
    public const FALLBACK =
        'Communication failed. Contact your administrator for assistance.';

    private const SAFE_MESSAGES = [
        'Campaign or recipient is no longer eligible for delivery.',
        'Missing or invalid email address.',
        'Missing or invalid mobile number.',
        'Missing or invalid WhatsApp mobile number.',
        'Missing or invalid recipient.',
        'Delivery outcome uncertain; reconcile before retrying.',
        'Ticket order or buyer contact is no longer eligible for this campaign.',
        'Registration is no longer eligible for confirmation or badge delivery.',
        'Badge unavailable or recipient contact changed before delivery.',
        'Unable to queue badge delivery. Please try again or contact your administrator.',
        'Communication preparation failed. Another attempt will be made automatically.',
        'Communication preparation failed after all retry attempts. Contact your administrator.',
        'Automatic communication job failed. Contact your administrator.',
        'Donation confirmation delivery failed.',
        'Donation or recipient is no longer eligible for confirmation.',
        'Unsupported donation confirmation channel.',
        'Unable to queue automatic communication. Contact your administrator.',
    ];

    public static function present(?string $error): ?string
    {
        if (blank($error)) {
            return null;
        }

        $error = trim($error);

        return in_array($error, self::SAFE_MESSAGES, true)
            ? $error
            : self::FALLBACK;
    }
}
