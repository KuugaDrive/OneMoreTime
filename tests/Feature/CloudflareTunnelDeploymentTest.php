<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\User;
use App\Models\Cabang;
use Illuminate\Support\Facades\URL;

class CloudflareTunnelDeploymentTest extends TestCase
{
    protected array $proxyHeaders = [
        'HTTP_X_FORWARDED_PROTO' => 'https',
        'HTTP_X_FORWARDED_HOST' => 'jne.f-fantasy.site',
        'HTTP_X_FORWARDED_FOR' => '203.0.113.195',
        'HTTP_X_FORWARDED_PORT' => '443',
        'REMOTE_ADDR' => '127.0.0.1',
    ];

    public function test_cloudflare_tunnel_proxy_headers_generate_https_and_domain_host(): void
    {
        $response = $this->call(
            'GET',
            '/login',
            [],
            [],
            [],
            $this->proxyHeaders
        );

        $response->assertStatus(200);

        $content = $response->getContent();

        // Form action harus memakai https dan host domain
        $this->assertStringContainsString('action="https://jne.f-fantasy.site/login"', $content);

        // Aset CSS dan JS harus memakai https dan host domain (mencegah Mixed Content)
        $this->assertStringContainsString('href="https://jne.f-fantasy.site/css/app.css"', $content);
        $this->assertStringContainsString('src="https://jne.f-fantasy.site/js/app.js"', $content);

        // Tidak boleh ada http://jne.f-fantasy.site atau localhost pada link aset/form
        $this->assertStringNotContainsString('http://jne.f-fantasy.site', $content);
        $this->assertStringNotContainsString('localhost:8000', $content);
    }

    public function test_client_ip_correctly_resolved_from_x_forwarded_for_when_proxy_is_trusted(): void
    {
        $response = $this->call(
            'GET',
            '/login',
            [],
            [],
            [],
            $this->proxyHeaders
        );

        $request = request();
        $this->assertEquals('203.0.113.195', $request->ip());
        $this->assertTrue($request->isSecure());
        $this->assertEquals('jne.f-fantasy.site', $request->getHost());
    }

    public function test_untrusted_remote_ip_cannot_spoof_forwarded_headers(): void
    {
        $response = $this->call(
            'GET',
            '/login',
            [],
            [],
            [],
            [
                'HTTP_X_FORWARDED_PROTO' => 'https',
                'HTTP_X_FORWARDED_HOST' => 'fake-domain.com',
                'HTTP_X_FORWARDED_FOR' => '198.51.100.1',
                'REMOTE_ADDR' => '192.168.1.100', // Bukan 127.0.0.1 / trusted proxy
            ]
        );

        $request = request();
        // Karena proxy tidak terpercaya, IP klien tetap REMOTE_ADDR asli
        $this->assertEquals('192.168.1.100', $request->ip());
        $this->assertFalse($request->isSecure());
    }

    public function test_redirect_uses_https_and_domain_when_behind_proxy(): void
    {
        $response = $this->call(
            'GET',
            '/dashboard',
            [],
            [],
            [],
            $this->proxyHeaders
        );

        $response->assertStatus(302);
        $response->assertRedirect('https://jne.f-fantasy.site/login');
    }

    public function test_session_cookie_has_secure_flag_on_production_config(): void
    {
        config(['session.secure' => true]);

        $response = $this->call(
            'GET',
            '/login',
            [],
            [],
            [],
            $this->proxyHeaders
        );

        $response->assertStatus(200);

        $cookies = $response->headers->getCookies();
        $sessionCookieName = config('session.cookie');
        $foundSessionCookie = false;

        foreach ($cookies as $cookie) {
            if ($cookie->getName() === $sessionCookieName || $cookie->getName() === 'XSRF-TOKEN') {
                $foundSessionCookie = true;
                $this->assertTrue($cookie->isSecure(), "Cookie {$cookie->getName()} harus berflag Secure");
            }
        }

        $this->assertTrue($foundSessionCookie, 'Session cookie harus ditemukan pada response');
    }

    public function test_full_workflow_login_navigate_save_form_behind_proxy_without_419(): void
    {
        $owner = User::where('role', 'owner')->first();
        $this->assertNotNull($owner, 'Owner user harus ada dari seeder');

        // 1. GET /login dengan proxy headers
        $loginPage = $this->call('GET', '/login', [], [], [], $this->proxyHeaders);
        $loginPage->assertStatus(200);

        // 2. POST /login autentikasi
        $loginResponse = $this->call(
            'POST',
            '/login',
            [
                'username' => $owner->username,
                'password' => 'password',
            ],
            [],
            [],
            $this->proxyHeaders
        );

        $loginResponse->assertStatus(302);
        $loginResponse->assertRedirect('https://jne.f-fantasy.site/dashboard');
        $this->assertAuthenticatedAs($owner);

        // 3. Pindah halaman ke /master/cabang
        $masterCabangPage = $this->call('GET', '/master/cabang', [], [], [], $this->proxyHeaders);
        $masterCabangPage->assertStatus(200);

        // 4. Simpan form (input cabang baru oleh Owner)
        $cabangTestId = 'CB-PROXY99';
        Cabang::where('id_cab', $cabangTestId)->forceDelete();

        $saveResponse = $this->call(
            'POST',
            '/master/cabang',
            [
                'id_cab' => $cabangTestId,
                'nama_cabang' => 'Cabang Proxy Test',
                'alamat' => 'Jl. Proxy Cloudflare No. 10',
                'nama_pic' => 'Budi Proxy',
                'no_hp' => '081234567890',
                'user_name_jne' => 'TESTPROXY',
            ],
            [],
            [],
            $this->proxyHeaders
        );

        // Verifikasi tidak terkena 419 (Page Expired / CSRF error)
        $this->assertNotEquals(419, $saveResponse->getStatusCode());
        $saveResponse->assertStatus(302);

        // Verifikasi data tersimpan
        $this->assertDatabaseHas('cabangs', [
            'id_cab' => $cabangTestId,
            'nama_cabang' => 'Cabang Proxy Test',
        ]);

        // Bersihkan data tes
        Cabang::where('id_cab', $cabangTestId)->forceDelete();
    }

    public function test_local_access_without_proxy_headers_remains_http(): void
    {
        $response = $this->call(
            'GET',
            '/login',
            [],
            [],
            [],
            [
                'HTTP_HOST' => 'localhost',
                'REMOTE_ADDR' => '127.0.0.1',
            ]
        );

        $response->assertStatus(200);
        $content = $response->getContent();

        // Di akses lokal http, form action dan aset harus bertipe http://
        $this->assertStringContainsString('action="http://localhost/login"', $content);
        $this->assertStringContainsString('href="http://localhost/css/app.css"', $content);
        $this->assertStringContainsString('src="http://localhost/js/app.js"', $content);
        $this->assertStringNotContainsString('https://localhost', $content);
    }
}
