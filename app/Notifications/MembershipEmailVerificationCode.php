<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class MembershipEmailVerificationCode extends Notification
{
    public function __construct(public readonly string $code) {}

    /**
     * Get the notification's delivery channels.
     *
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    /**
     * Get the mail representation of the notification.
     */
    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Kode verifikasi NEO PHOTO')
            ->greeting('Verifikasi email kamu')
            ->line("Kode verifikasi kamu: {$this->code}")
            ->line('Kode ini berlaku selama 5 menit dan hanya dapat digunakan sekali.')
            ->line('Abaikan email ini jika kamu tidak memulai pendaftaran.');
    }
}
