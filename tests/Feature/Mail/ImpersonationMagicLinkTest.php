<?php

namespace Tests\Feature\Mail;

use App\Mail\ImpersonationMagicLink;
use App\Models\Organization;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class ImpersonationMagicLinkTest extends TestCase
{
    use RefreshDatabase;

    private User $targetUser;

    private Organization $targetOrg;

    protected function setUp(): void
    {
        parent::setUp();

        $this->targetUser = User::factory()->create([
            'name' => 'Target User',
            'email' => 'target@example.com',
        ]);

        $this->targetOrg = Organization::factory()->create([
            'name' => 'Test Org',
        ]);
    }

    public function test_mailable_implements_should_queue()
    {
        $mailable = new ImpersonationMagicLink(
            url: 'https://example.com/impersonate/token',
            targetUser: $this->targetUser,
            organization: $this->targetOrg,
            reason: 'Testing impersonation',
            expiresAt: now()->addMinutes(15),
        );

        $this->assertInstanceOf(ShouldQueue::class, $mailable);
    }

    public function test_mailable_has_correct_view()
    {
        $mailable = new ImpersonationMagicLink(
            url: 'https://example.com/impersonate/token',
            targetUser: $this->targetUser,
            organization: $this->targetOrg,
            reason: 'Testing impersonation',
            expiresAt: $expiresAt = now()->addMinutes(15),
        );

        $content = $mailable->content();
        $this->assertEquals('emails.admin.impersonation-magic-link', $content->view);
    }

    public function test_mailable_envelope_has_human_readable_subject()
    {
        $mailable = new ImpersonationMagicLink(
            url: 'https://example.com/impersonate/token',
            targetUser: $this->targetUser,
            organization: $this->targetOrg,
            reason: 'Testing impersonation',
            expiresAt: now()->addMinutes(15),
        );

        $envelope = $mailable->envelope();
        $this->assertStringContainsString('Link de Impersonação', $envelope->subject);
        $this->assertStringContainsString('Target User', $envelope->subject);
    }

    public function test_mailable_renders_with_expected_data()
    {
        $expiresAt = Carbon::parse('2026-06-08 15:00:00');

        $mailable = new ImpersonationMagicLink(
            url: 'https://example.com/impersonate/test-token',
            targetUser: $this->targetUser,
            organization: $this->targetOrg,
            reason: 'Support ticket help',
            expiresAt: $expiresAt,
        );

        $mailable->assertSeeInHtml('target@example.com');
        $mailable->assertSeeInHtml('Target User');
        $mailable->assertSeeInHtml('Test Org');
        $mailable->assertSeeInHtml('Support ticket help');
        $mailable->assertSeeInHtml('https://example.com/impersonate/test-token');
    }

    public function test_mailable_is_queued_correctly()
    {
        Mail::fake();

        $admin = User::factory()->superAdmin()->create();

        Mail::to($admin)->queue(new ImpersonationMagicLink(
            url: 'https://example.com/impersonate/token',
            targetUser: $this->targetUser,
            organization: $this->targetOrg,
            reason: 'Testing queue',
            expiresAt: now()->addMinutes(15),
        ));

        Mail::assertQueued(ImpersonationMagicLink::class, function ($mail) use ($admin) {
            return $mail->hasTo($admin->email);
        });
    }
}
