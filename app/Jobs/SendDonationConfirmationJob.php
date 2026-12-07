<?php

namespace App\Jobs;

use App\Models\CommunicationLog;
use App\Services\PhoneNumberService;
use App\Services\SmsService;
use App\Services\WhatsAppService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Mail;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

class SendDonationConfirmationJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;
    public int $timeout = 60;

    public function __construct(
        public int $communicationLogId
    ) {
    }

    public function handle(
        SmsService $smsService,
        PhoneNumberService $phoneNumberService,
        WhatsAppService $whatsAppService
    ): void {
        $claimed = CommunicationLog::query()
            ->whereKey($this->communicationLogId)
            ->where('purpose', CommunicationLog::PURPOSE_DONATION_CONFIRMATION)
            ->whereIn('status', [
                CommunicationLog::STATUS_PENDING,
                CommunicationLog::STATUS_QUEUED,
            ])
            ->whereNull('sent_at')
            ->whereNull('delivered_at')
            ->whereNull('provider_message_id')
            ->update([
                'status' => CommunicationLog::STATUS_SENDING,
                'error' => null,
                'failed_at' => null,
            ]);

        if ($claimed !== 1) {
            return;
        }

        $providerAttempted = false;

        try {
            $log = CommunicationLog::query()
                ->with('donation.campaign')
                ->findOrFail($this->communicationLogId);

            $donation = $log->donation;

            if (! $donation
                || ! $donation->isCompleted()
                || ! $this->recipientStillBelongsToDonation(
                    $log,
                    $phoneNumberService
                )) {
                $log->markFailed(
                    'Donation or recipient is no longer eligible for confirmation.'
                );

                return;
            }

            if (! in_array($log->channel, [
                CommunicationLog::CHANNEL_EMAIL,
                CommunicationLog::CHANNEL_SMS,
                CommunicationLog::CHANNEL_WHATSAPP,
            ], true)) {
                $log->markFailed(
                    'Unsupported donation confirmation channel.'
                );

                return;
            }

            $log->increment('attempt_count');

            $providerAttempted = true;

            $providerMessageId = match ($log->channel) {
                CommunicationLog::CHANNEL_EMAIL => $this->sendEmail($log),
                CommunicationLog::CHANNEL_SMS => $this->sendSms(
                    $log,
                    $smsService
                ),
                CommunicationLog::CHANNEL_WHATSAPP => $this->sendWhatsApp(
                    $log,
                    $whatsAppService
                ),
            };

            CommunicationLog::query()
                ->whereKey($log->id)
                ->where('status', CommunicationLog::STATUS_SENDING)
                ->update([
                    'status' => CommunicationLog::STATUS_SENT,
                    'provider_message_id' => $providerMessageId,
                    'sent_at' => now(),
                    'error' => null,
                    'failed_at' => null,
                ]);
        } catch (Throwable $exception) {
            if ($providerAttempted) {
                CommunicationLog::query()
                    ->whereKey($this->communicationLogId)
                    ->where('status', CommunicationLog::STATUS_SENDING)
                    ->update([
                        'error' => 'Delivery outcome uncertain; reconcile before retrying.',
                    ]);

                \Illuminate\Support\Facades\Log::warning(
                    'Donation confirmation requires reconciliation.',
                    [
                        'communication_log_id' => $this->communicationLogId,
                        'exception_type' => $exception::class,
                    ]
                );

                return;
            }

            CommunicationLog::query()
                ->whereKey($this->communicationLogId)
                ->where('status', CommunicationLog::STATUS_SENDING)
                ->update([
                    'status' => CommunicationLog::STATUS_QUEUED,
                    'error' => 'Communication preparation failed. Another attempt will be made automatically.',
                    'queued_at' => now(),
                    'failed_at' => null,
                ]);

            throw $exception;
        }
    }

    private function sendEmail(
        CommunicationLog $log
    ): ?string {
        $subject = $log->subject ?: 'Donation confirmation';
        $body = (string) $log->message;

        Mail::raw(
            $body,
            function (Message $message) use ($log, $subject): void {
                $message
                    ->to($log->recipient)
                    ->subject($subject);
            }
        );

        return null;
    }

    private function sendSms(
        CommunicationLog $log,
        SmsService $smsService
    ): ?string {
        $result = $smsService->send(
            $log->recipient,
            (string) $log->message
        );

        return $result['provider_message_id'] ?? null;
    }

    private function sendWhatsApp(
        CommunicationLog $log,
        WhatsAppService $whatsAppService
    ): ?string {
        $donation = $log->donation;

        $result = $whatsAppService->sendTemplate(
            phone: $log->recipient,
            templateName: config(
                'services.whatsapp.templates.donation_confirmation',
                'donation_confirmation_en'
            ),
            languageCode: config(
                'services.whatsapp.default_language',
                'en'
            ),
            bodyParameters: [
                trim((string) $donation?->donor_name) ?: 'Donor',
                $donation?->campaign?->title ?? 'Donation campaign',
                strtoupper((string) $donation?->currency)
                    . ' '
                    . number_format((float) $donation?->amount, 2, '.', ','),
                (string) $donation?->reference,
            ],
        );

        if (! ($result['success'] ?? false)) {
            throw new RuntimeException(
                'WhatsApp provider did not confirm donation message submission.'
            );
        }

        return $result['provider_message_id'] ?? null;
    }

    private function recipientStillBelongsToDonation(
        CommunicationLog $log,
        PhoneNumberService $phoneNumberService
    ): bool {
        $donation = $log->donation;

        if (! $donation) {
            return false;
        }

        if ($log->isEmail()) {
            if (blank($donation->donor_email) || blank($log->recipient)) {
                return false;
            }

            return hash_equals(
                mb_strtolower(trim((string) $donation->donor_email)),
                mb_strtolower(trim((string) $log->recipient))
            );
        }

        if (! $log->isSms() && ! $log->isWhatsApp()) {
            return false;
        }

        try {
            $savedPhone = $phoneNumberService->normalize(
                $donation->donor_phone
            );
            $logPhone = $phoneNumberService->normalize(
                $log->recipient
            );
        } catch (InvalidArgumentException) {
            return false;
        }

        return filled($savedPhone)
            && filled($logPhone)
            && hash_equals($savedPhone, $logPhone);
    }

    public function failed(?Throwable $exception): void
    {
        $updated = CommunicationLog::query()
            ->whereKey($this->communicationLogId)
            ->where('purpose', CommunicationLog::PURPOSE_DONATION_CONFIRMATION)
            ->whereIn('status', [
                CommunicationLog::STATUS_PENDING,
                CommunicationLog::STATUS_QUEUED,
            ])
            ->whereNull('sent_at')
            ->whereNull('delivered_at')
            ->whereNull('provider_message_id')
            ->update([
                'status' => CommunicationLog::STATUS_FAILED,
                'failed_at' => now(),
                'error' => 'Donation confirmation delivery failed.',
            ]);

        if ($updated === 1 && $exception) {
            \Illuminate\Support\Facades\Log::warning(
                'Donation confirmation job permanently failed.',
                [
                    'communication_log_id' => $this->communicationLogId,
                    'exception_type' => $exception::class,
                ]
            );
        }
    }
}
