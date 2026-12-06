<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;

class MailTestMail extends Mailable
{
    public function build(): self
    {
        return $this->subject('Prueba de correo - ' . config('app.name'))
            ->view('emails.mail_test');
    }
}
