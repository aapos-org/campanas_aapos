<?php

namespace App\Notifications;

use App\Models\Campaign;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * To whoever asked for the approval: it was approved, or changes were requested.
 */
class CampaignApprovalDecided extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly Campaign $campaign,
        public readonly string $decidedBy,
        public readonly bool $approved,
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
            ->subject(($this->approved ? 'Campaña aprobada: ' : 'Cambios pedidos: ').$this->campaign->name)
            ->greeting("Hola, {$notifiable->name}")
            ->line($this->approved
                ? "{$this->decidedBy} aprobó la campaña «{$this->campaign->name}». Ya se puede enviar o programar."
                : "{$this->decidedBy} pidió cambios en la campaña «{$this->campaign->name}».");

        if (filled($this->note)) {
            $mail->line(($this->approved ? 'Comentario: ' : 'Qué cambiar: ').$this->note);
        }

        return $mail->action('Abrir la campaña', route('campaigns.review', $this->campaign))
            ->salutation('Saludos');
    }
}
