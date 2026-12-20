<?php

namespace App\Notifications;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Notifikasi umum SIMHIT: disimpan di database (lonceng di aplikasi) dan, bila penting
 * serta pengguna mengizinkan, dikirim lewat email melalui antrean.
 *
 * Isi notifikasi disusun oleh App\Support\Notifier untuk setiap peristiwa.
 */
class SimhitNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @param  string  $kind  jenis peristiwa, mis. "review.assigned"
     * @param  string|null  $path  tautan relatif di dalam aplikasi, mis. "/penilaian/12"
     * @param  string  $tone  warna penanda: accent, green, red, amber, blue
     * @param  string|null  $key  kunci unik untuk mencegah pengingat ganda
     */
    public function __construct(
        public string $kind,
        public string $title,
        public string $message,
        public ?string $path = null,
        public string $icon = 'fa-bell',
        public string $tone = 'accent',
        public bool $sendMail = true,
        public ?string $key = null,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        $channels = ['database'];

        if ($this->sendMail && Setting::enabled('mail_enabled') && $notifiable instanceof User && $notifiable->notify_by_email && $notifiable->email) {
            $channels[] = 'mail';
        }

        return $channels;
    }

    /**
     * Notifikasi di aplikasi langsung tersimpan; email lewat antrean agar aksi pengguna tidak tertahan server email.
     *
     * @return array<string, string>
     */
    public function viaConnections(): array
    {
        return ['database' => 'sync'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        // Email dibuat oleh queue worker yang berjalan lama; pastikan nama aplikasi terbaru yang dipakai.
        Setting::applyApplicationName();
        $appName = config('app.name');

        $mail = (new MailMessage)
            ->subject("[{$appName}] {$this->title}")
            ->greeting("Yth. {$notifiable->name},")
            ->line($this->message);

        if ($this->path) {
            $mail->action("Buka {$appName}", url($this->path));
        }

        return $mail
            ->line("Anda menerima email ini karena terdaftar sebagai pengguna {$appName}. Notifikasi email dapat dimatikan di halaman Profil.")
            ->salutation('Salam, '.Setting::get('lppm_name').' '.Setting::get('institution_name'));
    }

    /**
     * @return array{kind: string, title: string, message: string, path: ?string, icon: string, tone: string, key: ?string}
     */
    public function toArray(object $notifiable): array
    {
        return [
            'kind' => $this->kind,
            'title' => $this->title,
            'message' => $this->message,
            'path' => $this->path,
            'icon' => $this->icon,
            'tone' => $this->tone,
            'key' => $this->key,
        ];
    }

    public function databaseType(object $notifiable): string
    {
        return $this->kind;
    }
}
