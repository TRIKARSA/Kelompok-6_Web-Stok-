<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Services\TotpService;
use App\Services\TwoFactorService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class TwoFactorTest extends TestCase
{
    use RefreshDatabase;

    private function userDua(string $state = 'pekerja'): array
    {
        $user = ($state === 'pelanggan' ? User::factory()->pelanggan() : User::factory())->create();
        $service = app(TwoFactorService::class);
        $secret = $service->startSetup($user);
        $codes = $service->confirmSetup($user->fresh(), app(TotpService::class)->code($secret));

        return [$user->fresh(), $secret, $codes];
    }

    public function test_password_disimpan_sebagai_hash_bcrypt(): void
    {
        $user = User::factory()->create(['password' => 'RahasiaBanget1']);

        $raw = DB::table('users')->where('id', $user->id)->value('password');

        $this->assertNotSame('RahasiaBanget1', $raw);
        $this->assertStringStartsWith('$2y$', $raw);
        $this->assertTrue(Hash::check('RahasiaBanget1', $raw));
    }

    public function test_hash_lama_dengan_cost_rendah_diperbarui_saat_login(): void
    {
        $user = User::factory()->create();
        $lama = password_hash('password', PASSWORD_BCRYPT, ['cost' => 4]);
        config(['hashing.bcrypt.rounds' => 6]);
        Hash::forgetDrivers();
        DB::table('users')->where('id', $user->id)->update(['password' => $lama]);

        $this->post('/login', ['email' => $user->email, 'password' => 'password']);

        $baru = DB::table('users')->where('id', $user->id)->value('password');
        $this->assertNotSame($lama, $baru);
        $this->assertTrue(Hash::check('password', $baru));
    }

    public function test_rahasia_2fa_terenkripsi_di_database_dan_kode_pemulihan_di_hash(): void
    {
        [$user, $secret, $codes] = $this->userDua();

        $raw = DB::table('users')->where('id', $user->id)->first();

        $this->assertNotSame($secret, $raw->two_factor_secret);
        $this->assertStringNotContainsString($codes[0], $raw->two_factor_recovery_codes);
        $this->assertSame($secret, $user->two_factor_secret);
        $this->assertCount(8, $codes);
    }

    public function test_login_tanpa_2fa_tidak_berubah(): void
    {
        $user = User::factory()->create();

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect(route('dashboard', absolute: false));

        $this->assertAuthenticatedAs($user);
    }

    public function test_login_dengan_2fa_meminta_kode_dulu(): void
    {
        [$user] = $this->userDua();

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect(route('two-factor.login'));

        $this->assertGuest();
        $this->get('/two-factor-challenge')->assertOk();
        $this->get('/dashboard')->assertRedirect('/login');
    }

    public function test_kode_totp_benar_menyelesaikan_login(): void
    {
        [$user, $secret] = $this->userDua();

        $this->post('/login', ['email' => $user->email, 'password' => 'password']);
        $this->post('/two-factor-challenge', ['code' => app(TotpService::class)->code($secret)])
            ->assertRedirect(route('dashboard', absolute: false));

        $this->assertAuthenticatedAs($user);
    }

    public function test_kode_totp_salah_ditolak(): void
    {
        [$user] = $this->userDua();

        $this->post('/login', ['email' => $user->email, 'password' => 'password']);
        $this->post('/two-factor-challenge', ['code' => '000000'])->assertSessionHasErrors('code');

        $this->assertGuest();
    }

    public function test_kode_pemulihan_hanya_berlaku_sekali(): void
    {
        [$user, , $codes] = $this->userDua();

        $this->post('/login', ['email' => $user->email, 'password' => 'password']);
        $this->post('/two-factor-challenge', ['recovery_code' => $codes[0]])
            ->assertRedirect(route('dashboard', absolute: false));
        $this->assertAuthenticatedAs($user);

        $this->post('/logout');
        $this->post('/login', ['email' => $user->email, 'password' => 'password']);
        $this->post('/two-factor-challenge', ['recovery_code' => $codes[0]])->assertSessionHasErrors('recovery_code');
        $this->assertGuest();
    }

    public function test_percobaan_berlebih_membatalkan_tantangan(): void
    {
        [$user] = $this->userDua();

        $this->post('/login', ['email' => $user->email, 'password' => 'password']);
        for ($i = 0; $i < 5; $i++) {
            $this->post('/two-factor-challenge', ['code' => '000000']);
        }
        $this->post('/two-factor-challenge', ['code' => '000000'])->assertRedirect(route('login'));

        $this->get('/two-factor-challenge')->assertRedirect(route('login'));
    }

    public function test_tantangan_tanpa_login_dialihkan(): void
    {
        $this->get('/two-factor-challenge')->assertRedirect(route('login'));
    }

    public function test_pelanggan_dengan_2fa_juga_diminta_kode(): void
    {
        [$user, $secret] = $this->userDua('pelanggan');

        $this->post('/pelanggan/login', ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect(route('two-factor.login'));
        $this->assertGuest();

        $this->post('/two-factor-challenge', ['code' => app(TotpService::class)->code($secret)]);
        $this->assertAuthenticatedAs($user);
    }

    public function test_aktivasi_lewat_halaman_profil(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $this->post('/profile/two-factor')->assertSessionHas('status', 'two-factor-setup');
        $user->refresh();
        $this->assertFalse($user->hasTwoFactorEnabled());

        $this->post('/profile/two-factor/confirm', ['code' => '000000'])->assertSessionHasErrors('code', null, 'twoFactorConfirm');

        $this->post('/profile/two-factor/confirm', ['code' => app(TotpService::class)->code($user->two_factor_secret)])
            ->assertSessionHas('recovery_codes');
        $this->assertTrue($user->fresh()->hasTwoFactorEnabled());
        $this->get('/profile')->assertOk();
    }

    public function test_menonaktifkan_2fa_butuh_password(): void
    {
        [$user] = $this->userDua();
        $this->actingAs($user);

        $this->delete('/profile/two-factor', ['password' => 'salah'])
            ->assertSessionHasErrors('password', null, 'twoFactorPassword');
        $this->assertTrue($user->fresh()->hasTwoFactorEnabled());

        $this->delete('/profile/two-factor', ['password' => 'password']);
        $this->assertFalse($user->fresh()->hasTwoFactorEnabled());
    }
}
