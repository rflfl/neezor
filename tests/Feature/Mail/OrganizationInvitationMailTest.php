<?php

namespace Tests\Feature\Mail;

use App\Mail\OrganizationInvitationMail;
use App\Models\Organization;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class OrganizationInvitationMailTest extends TestCase
{
    use RefreshDatabase;

    private User $invitedBy;

    protected function setUp(): void
    {
        parent::setUp();

        $this->organization = Organization::factory()->create(['name' => 'Salão Teste']);
        $this->invitedBy = User::factory()->create(['name' => 'Admin Convidador']);
    }

    public function test_mailable_implements_should_queue()
    {
        $mailable = new OrganizationInvitationMail(
            url: 'https://example.com/convite/token',
            organization: $this->organization,
            role: 'attendant',
            invitedBy: $this->invitedBy,
            expiresAt: now()->addDays(7),
        );

        $this->assertInstanceOf(ShouldQueue::class, $mailable);
    }

    public function test_mailable_has_correct_view()
    {
        $mailable = new OrganizationInvitationMail(
            url: 'https://example.com/convite/token',
            organization: $this->organization,
            role: 'attendant',
            invitedBy: $this->invitedBy,
            expiresAt: now()->addDays(7),
        );

        $content = $mailable->content();
        $this->assertEquals('emails.organization.invitation', $content->view);
    }

    public function test_mailable_envelope_has_human_readable_subject()
    {
        $mailable = new OrganizationInvitationMail(
            url: 'https://example.com/convite/token',
            organization: $this->organization,
            role: 'attendant',
            invitedBy: $this->invitedBy,
            expiresAt: now()->addDays(7),
        );

        $envelope = $mailable->envelope();
        $this->assertStringContainsString('Salão Teste', $envelope->subject);
    }

    public function test_mailable_renders_with_expected_data()
    {
        $expiresAt = Carbon::parse('2026-08-08 15:00:00');

        $mailable = new OrganizationInvitationMail(
            url: 'https://example.com/convite/test-token',
            organization: $this->organization,
            role: 'attendant',
            invitedBy: $this->invitedBy,
            expiresAt: $expiresAt,
        );

        $mailable->assertSeeInHtml('Salão Teste');
        $mailable->assertSeeInHtml('Admin Convidador');
        $mailable->assertSeeInHtml('https://example.com/convite/test-token');
    }

    public function test_mailable_is_queued_correctly()
    {
        Mail::fake();

        Mail::to('convidado@example.com')->queue(new OrganizationInvitationMail(
            url: 'https://example.com/convite/token',
            organization: $this->organization,
            role: 'attendant',
            invitedBy: $this->invitedBy,
            expiresAt: now()->addDays(7),
        ));

        Mail::assertQueued(OrganizationInvitationMail::class, function ($mail) {
            return $mail->hasTo('convidado@example.com');
        });
    }
}
