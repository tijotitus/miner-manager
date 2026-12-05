<?php

namespace Tests\Feature;

use App\Models\Miner;
use App\Models\PoolChangeAudit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class MinerPoolTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_cannot_change_the_pool_of_another_users_miner(): void
    {
        $owner = User::factory()->create();
        $attacker = User::factory()->create();
        $miner = Miner::factory()->for($owner)->create([
            'pool_url' => 'stratum+tcp://owner-pool.example.com:3333',
        ]);

        $this->actingAs($attacker)
            ->put(route('miners.pool.update', $miner), [
                'pool_url' => 'stratum+tcp://attacker-pool.example.com:4444',
            ])
            ->assertForbidden();

        $this->assertSame('stratum+tcp://owner-pool.example.com:3333', $miner->fresh()->pool_url);
        $this->assertDatabaseCount('pool_change_audits', 0);
    }

    public function test_user_cannot_open_the_pool_form_of_another_users_miner(): void
    {
        $miner = Miner::factory()->create();

        $this->actingAs(User::factory()->create())
            ->get(route('miners.pool.edit', $miner))
            ->assertForbidden();
    }

    public function test_authorization_is_checked_before_validation(): void
    {
        // An attacker must get 403, not validation errors that confirm the miner exists.
        $miner = Miner::factory()->create();

        $this->actingAs(User::factory()->create())
            ->put(route('miners.pool.update', $miner), ['pool_url' => 'not-a-url'])
            ->assertForbidden();
    }

    public function test_guest_cannot_change_a_pool(): void
    {
        $miner = Miner::factory()->create();

        $this->put(route('miners.pool.update', $miner), [
            'pool_url' => 'stratum+tcp://evil.example.com:3333',
        ])->assertRedirect(route('login'));

        $this->assertDatabaseCount('pool_change_audits', 0);
    }

    public function test_owner_can_change_pool_and_the_change_is_audited(): void
    {
        $owner = User::factory()->create();
        $miner = Miner::factory()->for($owner)->create([
            'pool_url' => 'stratum+tcp://old.example.com:3333',
        ]);

        $this->actingAs($owner)
            ->withServerVariables(['REMOTE_ADDR' => '203.0.113.7'])
            ->withHeader('User-Agent', 'PHPUnit')
            ->put(route('miners.pool.update', $miner), [
                'pool_url' => 'stratum+ssl://new.example.com:443',
            ])
            ->assertRedirect(route('miners.pool.edit', $miner))
            ->assertSessionHasNoErrors();

        $this->assertSame('stratum+ssl://new.example.com:443', $miner->fresh()->pool_url);

        $audit = PoolChangeAudit::sole();
        $this->assertSame($owner->id, $audit->user_id);
        $this->assertSame($miner->id, $audit->miner_id);
        $this->assertSame('stratum+tcp://old.example.com:3333', $audit->old_pool_url);
        $this->assertSame('stratum+ssl://new.example.com:443', $audit->new_pool_url);
        $this->assertSame('203.0.113.7', $audit->ip_address);
        $this->assertSame('PHPUnit', $audit->user_agent);
        $this->assertNotNull($audit->created_at);
    }

    public function test_submitting_the_same_pool_url_writes_no_audit_entry(): void
    {
        $owner = User::factory()->create();
        $miner = Miner::factory()->for($owner)->create(['pool_url' => 'stratum+tcp://same.example.com:3333']);

        $this->actingAs($owner)
            ->put(route('miners.pool.update', $miner), ['pool_url' => 'stratum+tcp://same.example.com:3333'])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseCount('pool_change_audits', 0);
    }

    public function test_audit_records_cannot_be_modified_or_deleted(): void
    {
        $owner = User::factory()->create();
        $miner = Miner::factory()->for($owner)->create();

        $this->actingAs($owner)->put(route('miners.pool.update', $miner), [
            'pool_url' => 'stratum+tcp://new.example.com:3333',
        ]);

        $audit = PoolChangeAudit::sole();

        try {
            $audit->update(['new_pool_url' => 'stratum+tcp://forged.example.com:1']);
            $this->fail('Audit update should have thrown.');
        } catch (\LogicException) {
        }

        try {
            $audit->delete();
            $this->fail('Audit delete should have thrown.');
        } catch (\LogicException) {
        }

        $this->assertSame('stratum+tcp://new.example.com:3333', $audit->fresh()->new_pool_url);
    }

    public static function invalidPoolUrls(): array
    {
        return [
            'http scheme' => ['http://pool.example.com:3333'],
            'https scheme' => ['https://pool.example.com:443'],
            'unknown stratum transport' => ['stratum+udp://pool.example.com:3333'],
            'upper-case scheme' => ['STRATUM+TCP://pool.example.com:3333'],
            'javascript' => ['javascript:alert(1)'],
            'missing port' => ['stratum+tcp://pool.example.com'],
            'port out of range' => ['stratum+tcp://pool.example.com:70000'],
            'port zero' => ['stratum+tcp://pool.example.com:0'],
            'credentials in url' => ['stratum+tcp://user:pass@pool.example.com:3333'],
            'path' => ['stratum+tcp://pool.example.com:3333/../../etc'],
            'query string' => ['stratum+tcp://pool.example.com:3333?x=1'],
            'whitespace' => ['stratum+tcp://pool.example.com :3333'],
            'newline injection' => ["stratum+tcp://pool.example.com:3333\nX-Injected: 1"],
            'invalid host' => ['stratum+tcp://-bad-.example:3333'],
            'empty' => [''],
            'too long' => ['stratum+tcp://'.str_repeat('a', 250).'.com:3333'],
        ];
    }

    #[DataProvider('invalidPoolUrls')]
    public function test_invalid_pool_urls_are_rejected(string $poolUrl): void
    {
        $owner = User::factory()->create();
        $miner = Miner::factory()->for($owner)->create(['pool_url' => 'stratum+tcp://old.example.com:3333']);

        $this->actingAs($owner)
            ->put(route('miners.pool.update', $miner), ['pool_url' => $poolUrl])
            ->assertSessionHasErrors('pool_url');

        $this->assertSame('stratum+tcp://old.example.com:3333', $miner->fresh()->pool_url);
        $this->assertDatabaseCount('pool_change_audits', 0);
    }

    public static function validPoolUrls(): array
    {
        return [
            'tcp hostname' => ['stratum+tcp://btc.f2pool.com:3333'],
            'ssl hostname' => ['stratum+ssl://eu.ss.btc.com:443'],
            'ipv4' => ['stratum+tcp://10.0.0.5:3333'],
            'ipv6' => ['stratum+tcp://[2001:db8::1]:3333'],
        ];
    }

    #[DataProvider('validPoolUrls')]
    public function test_valid_pool_urls_are_accepted(string $poolUrl): void
    {
        $owner = User::factory()->create();
        $miner = Miner::factory()->for($owner)->create();

        $this->actingAs($owner)
            ->put(route('miners.pool.update', $miner), ['pool_url' => $poolUrl])
            ->assertSessionHasNoErrors();

        $this->assertSame($poolUrl, $miner->fresh()->pool_url);
    }

    public function test_pool_update_endpoint_is_rate_limited(): void
    {
        $owner = User::factory()->create();
        $miner = Miner::factory()->for($owner)->create();

        for ($i = 1; $i <= 10; $i++) {
            $this->actingAs($owner)
                ->put(route('miners.pool.update', $miner), ['pool_url' => "stratum+tcp://pool{$i}.example.com:3333"])
                ->assertRedirect();
        }

        $this->actingAs($owner)
            ->put(route('miners.pool.update', $miner), ['pool_url' => 'stratum+tcp://pool11.example.com:3333'])
            ->assertStatus(429);

        $this->assertSame('stratum+tcp://pool10.example.com:3333', $miner->fresh()->pool_url);
        $this->assertDatabaseCount('pool_change_audits', 10);
    }

    public function test_user_id_cannot_be_injected_when_creating_a_miner(): void
    {
        $me = User::factory()->create();
        $victim = User::factory()->create();

        $this->actingAs($me)->post(route('miners.store'), [
            'user_id' => $victim->id,
            'name' => 'Rig',
            'ip_address' => '192.168.1.20',
            'pool_url' => 'stratum+tcp://pool.example.com:3333',
            'worker_name' => 'rig01',
        ])->assertRedirect(route('miners.index'));

        $this->assertSame($me->id, Miner::sole()->user_id);
    }

    public function test_miner_creation_is_validated(): void
    {
        $this->actingAs(User::factory()->create())
            ->post(route('miners.store'), [
                'name' => '',
                'ip_address' => '999.1.1.1',
                'pool_url' => 'http://pool.example.com',
                'worker_name' => 'rig 01; rm -rf /',
            ])
            ->assertSessionHasErrors(['name', 'ip_address', 'pool_url', 'worker_name']);

        $this->assertDatabaseCount('miners', 0);
    }

    public function test_index_only_lists_the_users_own_miners(): void
    {
        $me = User::factory()->create();
        Miner::factory()->for($me)->create(['name' => 'My rig']);
        Miner::factory()->create(['name' => 'Somebody elses rig']);

        $this->actingAs($me)->get(route('miners.index'))
            ->assertOk()
            ->assertSee('My rig')
            ->assertDontSee('Somebody elses rig');
    }
}
