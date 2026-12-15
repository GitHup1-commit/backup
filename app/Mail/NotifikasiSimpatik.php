<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Salinan notifikasi aplikasi yang dikirim ke email penerima (bila NOTIFIKASI_EMAIL=true). */
class NotifikasiSimpatik extends Mailable
{
    use Queueable, SerializesModels;

    /** Siapkan email notifikasi: judul, isi pesan, tautan ke halaman terkait, dan nama penerima. */
    public function __construct(public string $judul, public string $pesan, public ?string $tautan = null, public string $nama = '')
    {
    }

    /** Subjek email: awalan [SIMPATIK-PBJ] diikuti judul notifikasi. */
    public function envelope(): Envelope
    {
        return new Envelope(subject: '[SIMPATIK-PBJ] ' . $this->judul);
    }

    /** Isi email memakai template markdown emails.notifikasi. */
    public function content(): Content
    {
        return new Content(markdown: 'emails.notifikasi');
    }
}
