<?php

namespace Tests\Feature\Api;

use App\Mail\OrganizationInvitationMail;
use App\Models\Organization;
use App\Models\OrganizationInvitation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class OrganizationInvitationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $attendant;

    protected function setUp(): void
    {
        parent::setUp();

        // UserFactory auto-attaches to the current tenant with role=admin.
        $this->admin = User::factory()->create();

        $this->attendant = User::factory()->create();
        $this->attendant->organizations()->updateExistingPivot($this->organization->id, ['role' => 'attendant']);
    }

    public function test_admin_can_invite_a_new_email()
    {
        Mail::fake();

        $response = $this->actingAs($this->admin)->postJson('/api/organization/invitations', [
            'email' => 'novo@example.com',
            'role' => 'attendant',
        ]);

        $response->assertCreated();
        $this->assertDatabaseHas('organization_invitations', [
            'organization_id' => $this->organization->id,
            'email' => 'novo@example.com',
            'role' => 'attendant',
        ]);

        Mail::assertQueued(OrganizationInvitationMail::class, function ($mail) {
            return $mail->hasTo('novo@example.com');
        });
    }

    public function test_attendant_cannot_invite()
    {
        $response = $this->actingAs($this->attendant)->postJson('/api/organization/invitations', [
            'email' => 'novo@example.com',
            'role' => 'attendant',
        ]);

        $response->assertForbidden();
    }

    public function test_invite_rejects_invalid_role()
    {
        $response = $this->actingAs($this->admin)->postJson('/api/organization/invitations', [
            'email' => 'novo@example.com',
            'role' => 'owner',
        ]);

        $response->assertUnprocessable()->assertJsonValidationErrors(['role']);
    }

    public function test_invite_rejects_email_already_a_member()
    {
        $response = $this->actingAs($this->admin)->postJson('/api/organization/invitations', [
            'email' => $this->attendant->email,
            'role' => 'admin',
        ]);

        $response->assertUnprocessable();
    }

    public function test_duplicate_pending_invite_is_revoked_and_replaced()
    {
        $first = OrganizationInvitation::factory()->create([
            'organization_id' => $this->organization->id,
            'email' => 'novo@example.com',
        ]);

        $response = $this->actingAs($this->admin)->postJson('/api/organization/invitations', [
            'email' => 'novo@example.com',
            'role' => 'attendant',
        ]);

        $response->assertCreated();
        $this->assertNotNull($first->fresh()->revoked_at);
        $this->assertSame(2, OrganizationInvitation::withoutGlobalScopes()->where('email', 'novo@example.com')->count());
    }

    public function test_admin_lists_only_pending_invitations()
    {
        OrganizationInvitation::factory()->create(['organization_id' => $this->organization->id, 'email' => 'pendente@example.com']);
        OrganizationInvitation::factory()->accepted()->create(['organization_id' => $this->organization->id, 'email' => 'aceito@example.com']);
        OrganizationInvitation::factory()->revoked()->create(['organization_id' => $this->organization->id, 'email' => 'revogado@example.com']);
        OrganizationInvitation::factory()->expired()->create(['organization_id' => $this->organization->id, 'email' => 'expirado@example.com']);

        $otherOrg = Organization::factory()->create();
        OrganizationInvitation::factory()->create(['organization_id' => $otherOrg->id, 'email' => 'outraorg@example.com']);

        $response = $this->actingAs($this->admin)->getJson('/api/organization/invitations');

        $response->assertOk()->assertJsonCount(1)->assertJsonFragment(['email' => 'pendente@example.com']);
    }

    public function test_admin_can_cancel_a_pending_invitation()
    {
        $invitation = OrganizationInvitation::factory()->create([
            'organization_id' => $this->organization->id,
            'email' => 'novo@example.com',
        ]);

        $response = $this->actingAs($this->admin)->deleteJson("/api/organization/invitations/{$invitation->id}");

        $response->assertOk();
        $this->assertNotNull($invitation->fresh()->revoked_at);
    }

    public function test_cannot_cancel_an_already_accepted_invitation()
    {
        $invitation = OrganizationInvitation::factory()->accepted()->create([
            'organization_id' => $this->organization->id,
            'email' => 'novo@example.com',
        ]);

        $response = $this->actingAs($this->admin)->deleteJson("/api/organization/invitations/{$invitation->id}");

        $response->assertUnprocessable();
    }

    public function test_attendant_cannot_cancel_invitations()
    {
        $invitation = OrganizationInvitation::factory()->create([
            'organization_id' => $this->organization->id,
            'email' => 'novo@example.com',
        ]);

        $response = $this->actingAs($this->attendant)->deleteJson("/api/organization/invitations/{$invitation->id}");

        $response->assertForbidden();
    }
}
