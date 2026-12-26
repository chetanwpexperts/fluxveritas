<?php
namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

final class ApprovalDigest extends Mailable
{
    /** @param array<int,object{kind:string,summary:string,risk:?string}> $items */
    public function __construct(public string $workspace, public array $items, public int $total) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'OutraqHQ: '.$this->total.' '.($this->total === 1 ? 'request needs' : 'requests need').' your approval');
    }

    public function content(): Content
    {
        return new Content(text: 'mail.approval-digest');
    }
}
