<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Socialite\Facades\Socialite;
use RuntimeException;
use SocialiteProviders\Manager\OAuth2\User as SsoUser;
use Tests\TestCase;

class SsoLoginTest extends TestCase
{
    use RefreshDatabase;

    private const SSO_ID = '5b1c7d1e-0000-4000-8000-000000000001';

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.keycloak' => [
            'client_id' => 'jars',
            'client_secret' => 'test-secret',
            'redirect' => 'http://localhost:8000/auth/sso/callback',
            'base_url' => 'http://keycloak.test',
            'realms' => 'jargas',
            'guzzle' => [],
        ]]);
    }

    /** Makes Keycloak answer the callback with this user. */
    private function fakeKeycloakUser(array $claims = []): void
    {
        $claims += [
            'sub' => self::SSO_ID,
            'email' => 'budi@example.com',
            'email_verified' => true,
            'roles' => ['sk'],
        ];

        $user = (new SsoUser)->setRaw($claims)->map(['id' => $claims['sub'], 'email' => $claims['email']]);
        $user->setAccessTokenResponseBody(['id_token' => 'test-id-token']);

        Socialite::shouldReceive('driver->enablePKCE->user')->andReturn($user);
    }

    private function assertSsoRejected(): void
    {
        $this->get('/auth/sso/callback')
            ->assertRedirect(route('login'))
            ->assertSessionHas('error');

        $this->assertGuest();
    }

    public function test_login_page_offers_sso_only_when_keycloak_is_configured(): void
    {
        $this->get('/login')->assertInertia(fn (Assert $page) => $page->where('ssoEnabled', true));

        config(['services.keycloak.client_id' => null]);

        $this->get('/login')->assertInertia(fn (Assert $page) => $page->where('ssoEnabled', false));
    }

    public function test_sso_button_goes_to_keycloak_with_pkce_and_state(): void
    {
        $url = $this->get('/auth/sso/redirect')->assertRedirect()->headers->get('Location');

        $this->assertStringStartsWith('http://keycloak.test/realms/jargas/protocol/openid-connect/auth?', $url);
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        $this->assertSame('jars', $query['client_id']);
        $this->assertSame('S256', $query['code_challenge_method']);
        $this->assertNotEmpty($query['code_challenge']);
        $this->assertNotEmpty($query['state']);
    }

    public function test_first_login_links_the_account_by_verified_email_and_copies_roles(): void
    {
        $user = User::factory()->create(['email' => 'budi@example.com']);
        $user->assignRole('sr');
        $this->fakeKeycloakUser(['roles' => ['sk', 'gas_in']]);

        $this->get('/auth/sso/callback')->assertRedirect();

        $this->assertAuthenticatedAs($user);
        $user = $user->fresh();
        $this->assertSame(self::SSO_ID, $user->sso_id);
        $this->assertNotNull($user->last_login);
        $this->assertEqualsCanonicalizing(['sk', 'gas_in'], $user->getAllActiveRoles());
    }

    public function test_role_revoked_in_keycloak_is_removed_at_the_next_login(): void
    {
        $user = User::factory()->create(['sso_id' => self::SSO_ID]);
        $user->assignRole('sk');
        $user->assignRole('admin');
        $this->fakeKeycloakUser(['roles' => ['sk']]);

        $this->get('/auth/sso/callback')->assertRedirect();

        $this->assertAuthenticatedAs($user);
        $this->assertSame(['sk'], $user->fresh()->getAllActiveRoles());
    }

    public function test_linked_account_is_found_by_sso_id_even_when_the_email_changed(): void
    {
        $user = User::factory()->create(['email' => 'lama@example.com', 'sso_id' => self::SSO_ID]);
        $this->fakeKeycloakUser(['email' => 'baru@example.com', 'email_verified' => false]);

        $this->get('/auth/sso/callback')->assertRedirect();

        $this->assertAuthenticatedAs($user);
    }

    public function test_unverified_email_can_not_claim_an_account(): void
    {
        $user = User::factory()->create(['email' => 'budi@example.com']);
        $this->fakeKeycloakUser(['email_verified' => false]);

        $this->assertSsoRejected();
        $this->assertNull($user->fresh()->sso_id);
    }

    public function test_account_linked_to_another_keycloak_user_can_not_be_claimed(): void
    {
        $user = User::factory()->create(['email' => 'budi@example.com', 'sso_id' => 'another-keycloak-user']);
        $this->fakeKeycloakUser();

        $this->assertSsoRejected();
        $this->assertSame('another-keycloak-user', $user->fresh()->sso_id);
    }

    public function test_unknown_user_is_rejected_and_not_created(): void
    {
        $this->fakeKeycloakUser();

        $this->assertSsoRejected();
        $this->assertDatabaseMissing('users', ['email' => 'budi@example.com']);
    }

    public function test_inactive_user_is_rejected(): void
    {
        User::factory()->create(['email' => 'budi@example.com', 'is_active' => false]);
        $this->fakeKeycloakUser();

        $this->assertSsoRejected();
    }

    public function test_user_without_a_known_jars_role_is_rejected_and_keeps_local_roles(): void
    {
        $user = User::factory()->create(['email' => 'budi@example.com']);
        $user->assignRole('sr');
        $this->fakeKeycloakUser(['roles' => ['head_manager']]);

        $this->assertSsoRejected();
        $this->assertSame(['sr'], $user->fresh()->getAllActiveRoles());
    }

    public function test_sso_login_keeps_the_id_token_for_logout(): void
    {
        User::factory()->create(['sso_id' => self::SSO_ID]);
        $this->fakeKeycloakUser();

        $this->get('/auth/sso/callback')->assertSessionHas('sso_id_token', 'test-id-token');
    }

    public function test_logout_after_sso_also_ends_the_keycloak_session(): void
    {
        $user = User::factory()->create(['sso_id' => self::SSO_ID]);
        $user->assignRole('sk');

        $url = $this->actingAs($user)->withSession(['sso_id_token' => 'test-id-token'])
            ->post('/logout')->assertRedirect()->headers->get('Location');

        $this->assertStringStartsWith('http://keycloak.test/realms/jargas/protocol/openid-connect/logout?', $url);
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        $this->assertSame(route('login'), $query['post_logout_redirect_uri']);
        $this->assertSame('jars', $query['client_id']);
        $this->assertSame('test-id-token', $query['id_token_hint']);
        $this->assertGuest();
        $this->assertNull(session('sso_id_token'));
    }

    public function test_logout_after_a_password_login_stays_in_this_app(): void
    {
        $user = User::factory()->create();
        $user->assignRole('sk');

        $this->actingAs($user)->post('/logout')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_failed_or_cancelled_sso_goes_back_to_the_login_page(): void
    {
        Socialite::shouldReceive('driver->enablePKCE->user')->andThrow(new RuntimeException('invalid state'));

        $this->assertSsoRejected();
    }
}
