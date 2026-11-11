<?php

namespace App\Providers;

use Native\Laravel\Facades\Window;
use Native\Laravel\Contracts\ProvidesPhpIni;

class NativeAppServiceProvider implements ProvidesPhpIni
{
    public function boot(): void
    {
        // Langsung buka window tanpa memanggil Artisan::call('migrate') di sini
        Window::open()
            ->title('Sistem Administrasi Keuangan')
            ->width(1280)
            ->height(800)
            ->showDevTools(true); // Membuka DevTools otomatis agar error UI/Network langsung terlihat
    }

    public function phpIni(): array
    {
        return [
            'memory_limit' => '512M',
            'display_errors' => '1',
            'error_reporting' => 'E_ALL',
        ];
    }
}