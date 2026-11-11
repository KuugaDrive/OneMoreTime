<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

class NativeConfigCommand extends Command
{
    protected $signature = 'native:config';
    protected $description = 'Return NativePHP config JSON for Electron runner';

    public function handle()
    {
        $config = [
            'app_id' => config('nativephp.app_id', 'com.jne.keuangan'),
            'app_name' => config('nativephp.app_name', 'Sistem Administrasi Keuangan'),
            'version' => config('nativephp.version', '1.0.0'),
            'author' => config('nativephp.author', 'Developer'),
            'description' => config('nativephp.description', 'Sistem Administrasi Keuangan Desktop'),
            'deeplink_scheme' => config('nativephp.deeplink_scheme', 'jne-keuangan'),
        ];

        $this->line(json_encode($config));

        return Command::SUCCESS;
    }
}