<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\URL;
use App\Models\User;

if (!function_exists('mb_split')) {
    function mb_split($pattern, $string, $limit = -1)
    {
        return preg_split('/' . $pattern . '/u', $string, $limit);
    }
}

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        if ($this->app->environment('production') || str_starts_with((string) config('app.url'), 'https://')) {
            if ($this->app->bound('request') && $this->app['request'] instanceof \Illuminate\Http\Request) {
                $host = $this->app['request']->getHost();
                if (!in_array($host, ['localhost', '127.0.0.1']) || $this->app['request']->isSecure()) {
                    URL::forceScheme('https');
                }
            }
        }

        // Auto-seed akun awal jika tabel users masih kosong (khusus instalasi baru)
        try {
            if (Schema::hasTable('users') && User::count() === 0) {
                Artisan::call('db:seed', ['--force' => true]);
            }
        } catch (\Throwable $e) {
            // Menghindari crash jika database belum siap saat booting awal
        }
    }
}