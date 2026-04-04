<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

class TestEmail extends Command
{
    protected $signature = 'test:email';
    protected $description = 'Test email sending';

    public function handle()
    {
        Mail::raw('Test email from Laravel School System', function ($m) {
            $m->to('ahmed12galaa@gmail.com')
              ->subject('Test Email');
        });
        $this->info('Email sent successfully!');
    }
}