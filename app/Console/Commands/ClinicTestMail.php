<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

class ClinicTestMail extends Command
{
    protected $signature = 'clinic:test-mail {email}';
    protected $description = 'Send one non-clinical mail configuration test';

    public function handle()
    {
        $email = strtolower(trim($this->argument('email')));
        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->error('A valid recipient email is required.'); return 1;
        }
        try {
            Mail::raw('This is an MSU-IIT Clinic EMR mail configuration test. It contains no patient information.', function ($message) use ($email) {
                $message->to($email)->subject('MSU-IIT Clinic EMR mail test');
            });
            $this->info('Test message accepted by the configured mailer.'); return 0;
        } catch (\Throwable $exception) {
            $this->error('Mail test failed: '.$exception->getMessage()); return 1;
        }
    }
}
