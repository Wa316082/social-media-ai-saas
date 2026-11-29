<?php
namespace App\Mail;

use Illuminate\Mail\Mailable;

class PlatformStaffInvitationMail extends Mailable
{
    public function __construct(public string $staffName, public string $invitationUrl) {}

    public function build(): static
    {
        return $this
            ->subject('Set up your platform staff account')
            ->view('mail.platform-staff-invitation');
    }
}
