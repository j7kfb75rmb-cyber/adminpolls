<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\User;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AdminAuthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(UserSeeder::class);
    }

    private function loginAs(string $login, string $password, array $server = [])
    {
        return $this->withServerVariables($server)->post(route('admin.login.store'), [
            'login' => $login,
            'password' => $password,
        ]);
    }

    private function failTimes(int $times, string $login = 'admin'): void
    {
        for ($i = 0; $i < $times; $i++) {
            $this->loginAs($login, 'wrong-password');
        }
    }

    public function test_guest_is_redirected_to_login_form(): void
    {
        $this->get('/admin')->assertRedirect(route('admin.login'));
    }

    public function test_login_form_is_shown_to_guest(): void
    {
        $this->get('/admin/login')
            ->assertOk()
            ->assertSee('Вход в админ-панель')
            ->assertSee('name="password"', false);
    }

    public function test_admin_can_log_in_and_session_id_is_regenerated(): void
    {
        $this->get('/admin/login');
        $before = session()->getId();

        $this->loginAs('admin', 'toor')->assertRedirect(route('admin.dashboard'));

        $this->assertAuthenticatedAs(User::where('login', 'admin')->first());
        $this->assertNotSame($before, session()->getId());
    }

    public function test_wrong_password_is_rejected_with_error(): void
    {
        $this->loginAs('admin', 'wrong')
            ->assertSessionHasErrors(['login' => 'Неверный логин или пароль.']);

        $this->assertGuest();
    }

    public function test_passwords_are_stored_only_as_hashes(): void
    {
        $user = User::where('login', 'analyst')->first();

        $this->assertNotSame('an@lyst-2026', $user->password);
        $this->assertTrue(Hash::check('an@lyst-2026', $user->password));
    }

    public function test_login_is_blocked_after_five_failed_attempts(): void
    {
        $this->failTimes(5);

        // даже верный пароль в период блокировки не пускает
        $response = $this->loginAs('admin', 'toor');

        $response->assertSessionHasErrors('login');
        $this->assertStringContainsString(
            'Повторите через',
            session('errors')->first('login')
        );
        $this->assertGuest();
    }

    public function test_lock_is_per_login_and_ip_pair(): void
    {
        $this->failTimes(5, 'admin');

        // другой IP с тем же логином — не заблокирован
        $this->loginAs('admin', 'toor', ['REMOTE_ADDR' => '10.0.0.2'])
            ->assertRedirect(route('admin.dashboard'));
    }

    public function test_lock_expires_after_sixty_seconds(): void
    {
        $this->failTimes(5);

        $this->travel(61)->seconds();

        $this->loginAs('admin', 'toor')->assertRedirect(route('admin.dashboard'));
    }

    public function test_successful_login_resets_failed_counter(): void
    {
        $this->failTimes(4);
        $this->loginAs('admin', 'toor')->assertRedirect();
        $this->post(route('admin.logout'));

        // счётчик начался заново: ещё 4 ошибки не блокируют
        $this->failTimes(4);
        $this->loginAs('admin', 'toor')->assertRedirect(route('admin.dashboard'));
    }

    public function test_logout_works_only_via_post_and_invalidates_session(): void
    {
        $this->loginAs('admin', 'toor');

        $this->assertContains($this->get('/admin/logout')->getStatusCode(), [404, 405]);
        $this->assertAuthenticated();

        $this->post(route('admin.logout'))->assertRedirect(route('admin.login'));
        $this->assertGuest();
        $this->get('/admin')->assertRedirect(route('admin.login'));
    }

    public function test_analyst_policy_forbids_changes_but_allows_viewing(): void
    {
        $analyst = User::where('login', 'analyst')->first();
        $admin = User::where('login', 'admin')->first();

        $this->assertTrue($analyst->can('viewAny', Category::class));
        $this->assertFalse($analyst->can('create', Category::class));
        $this->assertTrue($admin->can('create', Category::class));
    }
}
