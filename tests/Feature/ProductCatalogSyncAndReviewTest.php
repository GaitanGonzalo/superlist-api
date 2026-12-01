<?php

namespace Tests\Feature;

use App\Models\Products;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use Tymon\JWTAuth\Facades\JWTAuth;

class ProductCatalogSyncAndReviewTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private function getAuthHeaderForUser(User $user): array
    {
        $token = JWTAuth::fromUser($user);
        return ['Authorization' => 'Bearer ' . $token];
    }

    public function test_existing_seeded_products_default_to_approved(): void
    {
        $sample = Products::first();
        $this->assertNotNull($sample);
        $this->assertEquals(Products::REVIEW_APPROVED, $sample->review_status);
    }

    public function test_admin_created_product_is_auto_approved_and_collaborator_created_is_pending(): void
    {
        $admin = User::factory()->create(['role_id' => 3]);
        $collab = User::factory()->create(['role_id' => 2]);

        $adminRes = $this->withHeaders($this->getAuthHeaderForUser($admin))
            ->postJson('/api/products', [
                'name' => 'Producto Admin AutoAprobado',
                'ean_code' => '7798880001111',
            ]);

        $adminRes->assertStatus(201)
            ->assertJsonPath('data.review_status', Products::REVIEW_APPROVED)
            ->assertJsonPath('data.reviewed_by', $admin->id);
        $this->assertNotNull($adminRes->json('data.reviewed_at'));

        $collabRes = $this->withHeaders($this->getAuthHeaderForUser($collab))
            ->postJson('/api/products', [
                'name' => 'Producto Collab Pendiente',
                'ean_code' => '7798880001112',
            ]);

        $collabRes->assertStatus(201)
            ->assertJsonPath('data.review_status', Products::REVIEW_PENDING)
            ->assertJsonPath('data.reviewed_by', null);
    }

    public function test_visibility_filtering_by_role_and_review_status(): void
    {
        $admin = User::factory()->create(['role_id' => 3]);
        $collab1 = User::factory()->create(['role_id' => 2]);
        $collab2 = User::factory()->create(['role_id' => 2]);
        $standard = User::factory()->create(['role_id' => 1]);

        Products::create([
            'name' => 'UnicoVisTest Aprobado',
            'ean_code' => '7798880002001',
            'user_creator_id' => $collab1->id,
            'deleted' => 0,
            'review_status' => Products::REVIEW_APPROVED,
        ]);

        Products::create([
            'name' => 'UnicoVisTest Pendiente C1',
            'ean_code' => '7798880002002',
            'user_creator_id' => $collab1->id,
            'deleted' => 0,
            'review_status' => Products::REVIEW_PENDING,
        ]);

        Products::create([
            'name' => 'UnicoVisTest Pendiente C2',
            'ean_code' => '7798880002003',
            'user_creator_id' => $collab2->id,
            'deleted' => 0,
            'review_status' => Products::REVIEW_PENDING,
        ]);

        Products::create([
            'name' => 'UnicoVisTest Rechazado C1',
            'ean_code' => '7798880002004',
            'user_creator_id' => $collab1->id,
            'deleted' => 0,
            'review_status' => Products::REVIEW_REJECTED,
        ]);

        // Standard search without include_pending returns ONLY approved
        $stdRes = $this->withHeaders($this->getAuthHeaderForUser($standard))
            ->getJson('/api/products?search=UnicoVisTest');
        $stdRes->assertStatus(200);
        $this->assertCount(1, $stdRes->json('data'));
        $this->assertEquals('UnicoVisTest Aprobado', $stdRes->json('data.0.name'));

        // Standard user with include_pending=1 STILL only gets approved
        $stdResPending = $this->withHeaders($this->getAuthHeaderForUser($standard))
            ->getJson('/api/products?search=UnicoVisTest&include_pending=1');
        $this->assertCount(1, $stdResPending->json('data'));

        // Collaborator 1 with include_pending=1 sees approved + own pending + own rejected (3 items, NOT C2's pending)
        $c1Res = $this->withHeaders($this->getAuthHeaderForUser($collab1))
            ->getJson('/api/products?search=UnicoVisTest&include_pending=1');
        $c1Names = collect($c1Res->json('data'))->pluck('name')->all();
        $this->assertCount(3, $c1Names);
        $this->assertContains('UnicoVisTest Aprobado', $c1Names);
        $this->assertContains('UnicoVisTest Pendiente C1', $c1Names);
        $this->assertContains('UnicoVisTest Rechazado C1', $c1Names);
        $this->assertNotContains('UnicoVisTest Pendiente C2', $c1Names);

        // Admin with include_pending=1 sees ALL 4 items
        $adminAll = $this->withHeaders($this->getAuthHeaderForUser($admin))
            ->getJson('/api/products?search=UnicoVisTest&include_pending=1');
        $this->assertCount(4, $adminAll->json('data'));

        // Admin filtered by review_status=pending sees both pending items
        $adminPending = $this->withHeaders($this->getAuthHeaderForUser($admin))
            ->getJson('/api/products?search=UnicoVisTest&review_status=pending');
        $this->assertCount(2, $adminPending->json('data'));
    }

    public function test_admin_can_approve_and_reject_products_while_non_admin_is_forbidden(): void
    {
        $admin = User::factory()->create(['role_id' => 3]);
        $collab = User::factory()->create(['role_id' => 2]);
        $standard = User::factory()->create(['role_id' => 1]);

        $pending = Products::create([
            'name' => 'Producto Para Moderar',
            'ean_code' => '7798880003001',
            'user_creator_id' => $collab->id,
            'deleted' => 0,
            'review_status' => Products::REVIEW_PENDING,
        ]);

        // Non-admin attempts -> 403
        $this->withHeaders($this->getAuthHeaderForUser($collab))
            ->patchJson("/api/products/{$pending->id}/review", ['review_status' => 'approved'])
            ->assertStatus(403);

        $this->withHeaders($this->getAuthHeaderForUser($standard))
            ->patchJson("/api/products/{$pending->id}/review", ['review_status' => 'approved'])
            ->assertStatus(403);

        // Admin approves -> 200
        $approveRes = $this->withHeaders($this->getAuthHeaderForUser($admin))
            ->patchJson("/api/products/{$pending->id}/review", ['review_status' => 'approved']);
        $approveRes->assertStatus(200)
            ->assertJsonPath('data.review_status', Products::REVIEW_APPROVED)
            ->assertJsonPath('data.reviewed_by', $admin->id);

        // Admin rejects -> 200
        $rejectRes = $this->withHeaders($this->getAuthHeaderForUser($admin))
            ->patchJson("/api/products/{$pending->id}/review", ['review_status' => 'rejected']);
        $rejectRes->assertStatus(200)
            ->assertJsonPath('data.review_status', Products::REVIEW_REJECTED);
    }

    public function test_full_and_incremental_delta_sync_endpoint(): void
    {
        $admin = User::factory()->create(['role_id' => 3]);
        $collab = User::factory()->create(['role_id' => 2]);
        $standard = User::factory()->create(['role_id' => 1]);

        // Clear seeded products so counts are deterministic and fast
        Products::query()->delete();

        $t0 = Carbon::now()->subMinutes(10);
        Carbon::setTestNow($t0);

        $prodApprovedOld = Products::create([
            'name' => 'Sync Prod Old Approved',
            'ean_code' => '7798880004001',
            'user_creator_id' => $admin->id,
            'deleted' => 0,
            'review_status' => Products::REVIEW_APPROVED,
        ]);

        $prodToRejectLater = Products::create([
            'name' => 'Sync Prod To Reject',
            'ean_code' => '7798880004002',
            'user_creator_id' => $admin->id,
            'deleted' => 0,
            'review_status' => Products::REVIEW_APPROVED,
        ]);

        $prodPending = Products::create([
            'name' => 'Sync Prod Pending',
            'ean_code' => '7798880004003',
            'user_creator_id' => $collab->id,
            'deleted' => 0,
            'review_status' => Products::REVIEW_PENDING,
        ]);

        // 1. Full initial sync at t0 + 1 min
        Carbon::setTestNow($t0->copy()->addMinute());
        $fullRes = $this->withHeaders($this->getAuthHeaderForUser($standard))
            ->getJson('/api/products/sync?per_page=10&page=1');

        $fullRes->assertStatus(200)
            ->assertJson(['success' => true])
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('meta.current_page', 1)
            ->assertJsonPath('meta.last_page', 1);

        $syncedIds = collect($fullRes->json('data'))->pluck('id')->all();
        $this->assertContains($prodApprovedOld->id, $syncedIds);
        $this->assertContains($prodToRejectLater->id, $syncedIds);
        $this->assertNotContains($prodPending->id, $syncedIds);

        $serverTime1 = $fullRes->json('meta.server_time');
        $this->assertNotEmpty($serverTime1);

        // 2. At t0 + 3 min: Admin approves prodPending AND rejects prodToRejectLater
        Carbon::setTestNow($t0->copy()->addMinutes(3));
        $this->withHeaders($this->getAuthHeaderForUser($admin))
            ->patchJson("/api/products/{$prodPending->id}/review", ['review_status' => 'approved'])
            ->assertStatus(200);

        $this->withHeaders($this->getAuthHeaderForUser($admin))
            ->patchJson("/api/products/{$prodToRejectLater->id}/review", ['review_status' => 'rejected'])
            ->assertStatus(200);

        // 3. Delta sync at t0 + 4 min using since = serverTime1
        Carbon::setTestNow($t0->copy()->addMinutes(4));
        $deltaRes = $this->withHeaders($this->getAuthHeaderForUser($standard))
            ->getJson('/api/products/sync?since=' . urlencode($serverTime1));

        $deltaRes->assertStatus(200)
            ->assertJsonPath('meta.total', 1);

        $deltaIds = collect($deltaRes->json('data'))->pluck('id')->all();
        $this->assertEquals([$prodPending->id], $deltaIds);

        $removedIds = $deltaRes->json('removed_ids');
        $this->assertEquals([$prodToRejectLater->id], $removedIds);

        Carbon::setTestNow(); // reset clock
    }
}
