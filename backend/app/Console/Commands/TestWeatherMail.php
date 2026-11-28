<?php
namespace App\Console\Commands;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;
class TestWeatherMail extends Command
{
    protected $signature = 'weather:mail-test {email}';
    protected $description = 'Send an explicit test message using the configured mail transport';
    public function handle(): int
    {
        $email = (string) $this->argument('email');
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->error('Invalid email address.');
            return self::FAILURE;
        }
        try {
            Mail::raw('WeatherTrack SMTP transport test. This is not a weather alert.', fn ($message) => $message->to($email)->subject('WeatherTrack SMTP test'));
            $this->info('Test message accepted by configured mail transport.');
            return self::SUCCESS;
        } catch (\Throwable $error) {
            $this->error($error->getMessage());
            return self::FAILURE;
        }
    }
}
