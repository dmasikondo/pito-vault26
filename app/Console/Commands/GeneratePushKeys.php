<?php

namespace App\Console\Commands;

use App\Support\Push\VapidToken;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('pitovault:push-keys {--show : Display the keys instead of writing them to .env}')]
#[Description('Generate the key pair used to send push notifications to staff browsers')]
class GeneratePushKeys extends Command
{
    /**
     * Execute the console command. Existing keys are never replaced, because
     * every device with push turned on would stop receiving notifications.
     */
    public function handle(): int
    {
        $keys = VapidToken::generateKeys();
        $lines = [
            'PITOVAULT_PUSH_PUBLIC_KEY' => $keys['public'],
            'PITOVAULT_PUSH_PRIVATE_KEY' => $keys['private'],
        ];

        if ($this->option('show')) {
            foreach ($lines as $name => $value) {
                $this->line("{$name}={$value}");
            }

            return self::SUCCESS;
        }

        if (filled(config('pitovault.push.public_key')) || filled(config('pitovault.push.private_key'))) {
            $this->error('Push keys are already set. Replacing them would turn push notifications off on every device.');

            return self::FAILURE;
        }

        $envPath = $this->laravel->environmentFilePath();

        if (! is_file($envPath)) {
            $this->error('No .env file found.');

            return self::FAILURE;
        }

        $contents = file_get_contents($envPath);

        foreach ($lines as $name => $value) {
            $pattern = '/^'.$name.'=.*$/m';
            $line = "{$name}={$value}";

            $contents = preg_match($pattern, $contents)
                ? preg_replace($pattern, $line, $contents)
                : rtrim($contents).PHP_EOL.$line.PHP_EOL;
        }

        file_put_contents($envPath, $contents);

        $this->info('Push keys written to .env. Back them up: new keys disconnect every device that has push turned on.');

        return self::SUCCESS;
    }
}
