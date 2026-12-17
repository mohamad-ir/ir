<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Notification about a consultation. Deliberately says nothing about the case except its
 * reference: no title, topic, clinical text, file names or reviewer comments ever leave the site.
 */
class ConsultationUpdate extends Mailable
{
    use Queueable;

    /** Emails are always English, whatever language the dashboard is shown in. */
    public $locale = 'en';

    public function __construct(public string $reference, public string $headline, public string $text, public string $url, public string $button = 'Open the case') {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "Consultation {$this->reference}: {$this->headline}");
    }

    public function content(): Content
    {
        return new Content(view: 'emails.consultation');
    }
}
