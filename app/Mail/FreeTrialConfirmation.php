<?php

namespace App\Mail;

use App\Models\Setting;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class FreeTrialConfirmation extends Mailable
{
    use Queueable, SerializesModels;

    public array $data;

    public string $platformName;

    public string $supportEmail;

    public string $supportPhone;

    /**
     * Create a new message instance.
     */
    public function __construct(array $data)
    {
        $this->data = $data;
        $this->platformName = Setting::get('platform_name', 'OlympiaScholar');
        $this->supportEmail = Setting::get('support_email', config('company.email'));
        $this->supportPhone = Setting::get('support_phone', config('company.phone'));
    }

    /**
     * Get the message envelope.
     */
    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Your Free Trial Booking on '.$this->platformName.' is Confirmed!',
        );
    }

    /**
     * Get the message content definition.
     */
    public function content(): Content
    {
        return new Content(
            view: 'emails.free-trial-confirmation',
        );
    }

    /**
     * Get the attachments for the message.
     */
    public function attachments(): array
    {
        return [];
    }
}
