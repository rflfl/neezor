<?php

namespace Tests\Feature\Api;

use App\Models\Organization;
use App\Models\OrganizationInvitation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class OrganizationInvitationAcceptTest extends TestCase
{
    use RefreshDatabase;

    private Organization $targetOrg;

    protected function setUp(): void
    {
        parent::setUp();
        $this->targetOrg = Organization::factory()->create(['name' => 'Salão Convite']);
    }

    private function signedShowUrl(string $token): string
    {
        return URL::temporarySignedRoute('invitations.show', now()->addDays(7), ['token' => $token]);
    }

    public function test_show_returns_404_for_unknown_token()
    {
        $url = $this->signedShowUrl('nonexistent-token');

        $this->withoutVite()->get($url)->assertNotFound();
    }

    public function test_show_returns_404_for_expired_token()
    {
        $invitation = OrganizationInvitation::factory()->expired()->withToken('plain-token')->create([
            'organization_id' => $this->targetOrg->id,
        ]);

        $this->withoutVite()->get($this->signedShowUrl('plain-token'))->assertNotFound();
    }

    public function test_show_returns_404_for_revoked_token()
    {
        OrganizationInvitation::factory()->revoked()->withToken('plain-token')->create([
            'organization_id' => $this->targetOrg->id,
        ]);

        $this->withoutVite()->get($this->signedShowUrl('plain-token'))->assertNotFound();
    }

    public function test_show_returns_404_for_already_accepted_token()
    {
        OrganizationInvitation::factory()->accepted()->withToken('plain-token')->create([
            'organization_id' => $this->targetOrg->id,
        ]);

        $this->withoutVite()->get($this->signedShowUrl('plain-token'))->assertNotFound();
    }

    public function test_show_indicates_no_existing_account_for_new_email()
    {
        OrganizationInvitation::factory()->withToken('plain-token')->create([
            'organization_id' => $this->targetOrg->id,
            'email' => 'novo@example.com',
            'role' => 'attendant',
        ]);

        $response = $this->withoutVite()->get($this->signedShowUrl('plain-token'));

        $response->assertOk()->assertInertia(fn ($page) => $page
            // shouldExist=false: the Vue file itself is a separate frontend task (T8); this test
            // only asserts the backend's props/component-name contract.
            ->component('Invitations/Accept', false)
            ->where('token', 'plain-token')
            ->where('organization.name', 'Salão Convite')
            ->where('email', 'novo@example.com')
            ->where('role', 'attendant')
            ->where('email_has_account', false)
        );
    }

    public function test_show_sets_intended_url_when_visitor_not_authenticated_as_invited_email()
    {
        User::factory()->create(['email' => 'existente@example.com']);

        OrganizationInvitation::factory()->withToken('plain-token')->create([
            'organization_id' => $this->targetOrg->id,
            'email' => 'existente@example.com',
        ]);

        $url = $this->signedShowUrl('plain-token');
        $response = $this->withoutVite()->get($url);

        $response->assertOk()->assertInertia(fn ($page) => $page
            ->where('email_has_account', true)
            ->where('viewer_matches', false)
        );
        $this->assertSame($url, session('url.intended'));
    }

    public function test_show_marks_viewer_matches_when_authenticated_with_invited_email()
    {
        $user = User::factory()->create(['email' => 'existente@example.com']);

        OrganizationInvitation::factory()->withToken('plain-token')->create([
            'organization_id' => $this->targetOrg->id,
            'email' => 'existente@example.com',
        ]);

        $response = $this->actingAs($user)->withoutVite()->get($this->signedShowUrl('plain-token'));

        $response->assertOk()->assertInertia(fn ($page) => $page
            ->where('email_has_account', true)
            ->where('viewer_matches', true)
        );
    }

    public function test_accept_creates_account_when_email_has_none()
    {
        $invitation = OrganizationInvitation::factory()->withToken('plain-token')->create([
            'organization_id' => $this->targetOrg->id,
            'email' => 'novo@example.com',
            'role' => 'attendant',
        ]);

        $response = $this->postJson('/api/invitations/plain-token/accept', [
            'name' => 'Novo Membro',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
        ]);

        $response->assertCreated();

        $user = User::where('email', 'novo@example.com')->first();
        $this->assertNotNull($user);
        $this->assertSame('Novo Membro', $user->name);
        $this->assertTrue($user->belongsToOrganization($this->targetOrg->id));
        $this->assertSame('attendant', $user->getRoleForOrganization($this->targetOrg));
        $this->assertSame($this->targetOrg->id, $user->fresh()->current_organization_id);
        $this->assertAuthenticatedAs($user);

        $this->assertNotNull($invitation->fresh()->accepted_at);
    }

    public function test_accept_requires_name_and_password_for_new_account()
    {
        OrganizationInvitation::factory()->withToken('plain-token')->create([
            'organization_id' => $this->targetOrg->id,
            'email' => 'novo@example.com',
        ]);

        $response = $this->postJson('/api/invitations/plain-token/accept', []);

        $response->assertUnprocessable()->assertJsonValidationErrors(['name', 'password']);
    }

    public function test_accept_attaches_authenticated_user_with_matching_email()
    {
        $user = User::factory()->create(['email' => 'existente@example.com']);

        OrganizationInvitation::factory()->withToken('plain-token')->create([
            'organization_id' => $this->targetOrg->id,
            'email' => 'existente@example.com',
            'role' => 'admin',
        ]);

        $response = $this->actingAs($user)->postJson('/api/invitations/plain-token/accept');

        $response->assertCreated();
        $this->assertTrue($user->belongsToOrganization($this->targetOrg->id));
        $this->assertSame('admin', $user->getRoleForOrganization($this->targetOrg));
        $this->assertSame($this->targetOrg->id, $user->fresh()->current_organization_id);
    }

    public function test_accept_rejects_when_email_has_account_but_visitor_not_authenticated()
    {
        User::factory()->create(['email' => 'existente@example.com']);

        OrganizationInvitation::factory()->withToken('plain-token')->create([
            'organization_id' => $this->targetOrg->id,
            'email' => 'existente@example.com',
        ]);

        $response = $this->postJson('/api/invitations/plain-token/accept');

        $response->assertStatus(409);
        $this->assertFalse(
            User::where('email', 'existente@example.com')->first()->belongsToOrganization($this->targetOrg->id)
        );
    }

    public function test_accept_rejects_when_authenticated_with_different_email_than_invite()
    {
        $wrongUser = User::factory()->create(['email' => 'outro@example.com']);
        User::factory()->create(['email' => 'existente@example.com']);

        OrganizationInvitation::factory()->withToken('plain-token')->create([
            'organization_id' => $this->targetOrg->id,
            'email' => 'existente@example.com',
        ]);

        $response = $this->actingAs($wrongUser)->postJson('/api/invitations/plain-token/accept');

        $response->assertStatus(409);
        $this->assertFalse($wrongUser->belongsToOrganization($this->targetOrg->id));
    }

    public function test_accept_does_not_duplicate_signup_on_repeated_sequential_call()
    {
        // Sequential repeat, not true concurrency: once accepted_at is set, findValidInvitation()
        // filters it out at the initial query — same 404 as any other invalid token, per the
        // deliberate "don't leak why a token is invalid" decision in design.md. The 403
        // "already used" branch inside accept()'s locked transaction exists for a genuine race
        // (two requests both passing the initial filter before either commits) and isn't
        // reachable from a single-process sequential test like this one.
        OrganizationInvitation::factory()->withToken('plain-token')->create([
            'organization_id' => $this->targetOrg->id,
            'email' => 'novo@example.com',
        ]);

        $payload = [
            'name' => 'Novo Membro',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
        ];

        $this->postJson('/api/invitations/plain-token/accept', $payload)->assertCreated();

        $response = $this->postJson('/api/invitations/plain-token/accept', $payload);
        $response->assertNotFound();

        $this->assertSame(1, User::where('email', 'novo@example.com')->count());
    }

    public function test_accept_returns_404_for_unknown_token()
    {
        $this->postJson('/api/invitations/nonexistent/accept')->assertNotFound();
    }
}
