<?php

namespace App\Notifications;

use App\Models\Campaign;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * To the people who can approve: a campaign is waiting for them. Queued, so a mail
 * problem never stops the request itself.
 */
class CampaignApprovalRequested extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly Campaign $campaign,
        public readonly string $requestedBy,
        public readonly ?string $note,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject('Campaña por aprobar: '.$this->campaign->name)
            ->greeting("Hola, {$notifiable->name}")
            ->line("{$this->requestedBy} te pide aprobar la campaña «{$this->campaign->name}».");

        if (filled($this->note)) {
            $mail->line('Nota: '.$this->note);
        }

        return $mail->action('Revisar la campaña', route('campaigns.review', $this->campaign))
            ->line('No se podrá enviar hasta que alguien con permiso de aprobación la apruebe.')
            ->salutation('Saludos');
    }
}
