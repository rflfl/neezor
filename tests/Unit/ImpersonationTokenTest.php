<?php

namespace Tests\Unit;

use App\Models\ImpersonationToken;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class ImpersonationTokenTest extends TestCase
{
    use RefreshDatabase;

    public function test_creates_token_with_hashed_plaintext()
    {
        $plaintext = Str::random(64);
        $hash = hash('sha256', $plaintext);

        $actor = User::factory()->create();
        $target = User::factory()->create();
        $org = Organization::factory()->create();

        $token = ImpersonationToken::create([
            'token_hash' => $hash,
            'actor_id' => $actor->id,
            'target_user_id' => $target->id,
            'organization_id' => $org->id,
            'reason' => 'Testing token hash storage',
            'expires_at' => now()->addMinutes(15),
        ]);

        $this->assertDatabaseHas('impersonation_tokens', [
            'id' => $token->id,
            'token_hash' => $hash,
        ]);

        $this->assertSame($hash, $token->token_hash);
        $this->assertNotSame($plaintext, $token->token_hash);
    }

    public function test_model_does_not_have_updated_at()
    {
        $token = ImpersonationToken::factory()->create();

        $this->assertFalse($token->timestamps);
        $this->assertNull($token->updated_at);
    }

    public function test_model_has_expected_relations()
    {
        $actor = User::factory()->create();
        $target = User::factory()->create();
        $org = Organization::factory()->create();

        $token = ImpersonationToken::factory()->create([
            'actor_id' => $actor->id,
            'target_user_id' => $target->id,
            'organization_id' => $org->id,
        ]);

        $this->assertTrue($token->actor()->exists());
        $this->assertTrue($token->targetUser()->exists());
        $this->assertTrue($token->organization()->exists());
        $this->assertEquals($actor->id, $token->actor->id);
        $this->assertEquals($target->id, $token->targetUser->id);
        $this->assertEquals($org->id, $token->organization->id);
    }

    public function test_expired_state_factory_sets_past_expires_at()
    {
        $token = ImpersonationToken::factory()->expired()->create();

        $this->assertTrue($token->expires_at->isPast());
    }

    public function test_used_state_factory_sets_used_at()
    {
        $token = ImpersonationToken::factory()->used()->create();

        $this->assertNotNull($token->used_at);
    }

    public function test_revoked_state_factory_sets_revoked_at()
    {
        $token = ImpersonationToken::factory()->revoked()->create();

        $this->assertNotNull($token->revoked_at);
    }
}
