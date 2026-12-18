<?php

namespace Tests\Feature;

use App\Models\Plan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PlanDeleteTest extends TestCase
{
    use RefreshDatabase;

    /**
     * 一般ユーザー（メールアドレスが数字始まり）を作成する
     */
    private function makeStudent(string $email): User
    {
        return User::factory()->create([
            'email' => $email,
            'password' => 'password',
        ]);
    }

    /**
     * 指定ユーザー所有のプランを作成する
     */
    private function makePlan(User $user, string $title = 'テストプラン'): Plan
    {
        return Plan::create([
            'user_id' => $user->id,
            'title' => $title,
            'description' => 'テスト用の説明',
            'start_date' => '2026-03-01',
            'end_date' => '2026-03-02',
            'is_public' => true,
        ]);
    }

    public function test_user_can_delete_own_plan(): void
    {
        $user = $this->makeStudent('29202920@seiei.ac.jp');
        $plan = $this->makePlan($user);
        $token = $user->createToken('test')->plainTextToken;

        $this->deleteJson("/api/plans/{$plan->id}", [], [
            'Authorization' => "Bearer {$token}",
        ])->assertStatus(204);

        $this->assertDatabaseMissing('plans', ['id' => $plan->id]);
    }

    public function test_user_cannot_delete_another_users_plan(): void
    {
        $owner = $this->makeStudent('29202920@seiei.ac.jp');
        $other = $this->makeStudent('29202921@seiei.ac.jp');
        $plan = $this->makePlan($owner, '他人のプラン');
        $token = $other->createToken('test')->plainTextToken;

        $this->deleteJson("/api/plans/{$plan->id}", [], [
            'Authorization' => "Bearer {$token}",
        ])->assertStatus(403);

        $this->assertDatabaseHas('plans', ['id' => $plan->id]);
    }

    public function test_guest_cannot_delete_plan(): void
    {
        $owner = $this->makeStudent('29202920@seiei.ac.jp');
        $plan = $this->makePlan($owner);

        $this->deleteJson("/api/plans/{$plan->id}")->assertStatus(401);

        $this->assertDatabaseHas('plans', ['id' => $plan->id]);
    }

    public function test_admin_can_delete_any_plan(): void
    {
        $owner = $this->makeStudent('29202920@seiei.ac.jp');
        $admin = $this->makeStudent('teacher@seiei.ac.jp');
        $plan = $this->makePlan($owner);
        $token = $admin->createToken('test')->plainTextToken;

        $this->deleteJson("/api/plans/{$plan->id}", [], [
            'Authorization' => "Bearer {$token}",
        ])->assertStatus(204);

        $this->assertDatabaseMissing('plans', ['id' => $plan->id]);
    }

    public function test_plan_list_exposes_owner_only_delete_permission(): void
    {
        $me = $this->makeStudent('29202921@seiei.ac.jp');
        $other = $this->makeStudent('29202920@seiei.ac.jp');

        $myPlan = $this->makePlan($me, '自分のプラン');
        $othersPlan = $this->makePlan($other, '他人のプラン');

        $token = $me->createToken('test')->plainTextToken;

        $response = $this->getJson('/api/plans', [
            'Authorization' => "Bearer {$token}",
        ]);

        $response->assertStatus(200);

        $plans = collect($response->json('data'));

        $mine = $plans->firstWhere('id', $myPlan->id);
        $theirs = $plans->firstWhere('id', $othersPlan->id);

        $this->assertNotNull($mine);
        $this->assertNotNull($theirs);

        // 自分のプランのみ削除可能
        $this->assertTrue($mine['is_owner']);
        $this->assertTrue($mine['can_delete']);

        // 他人のプランは閲覧できるが削除はできない
        $this->assertFalse($theirs['is_owner']);
        $this->assertTrue($theirs['can_view']);
        $this->assertFalse($theirs['can_delete']);
    }

    public function test_folder_plans_expose_owner_only_delete_permission(): void
    {
        $me = $this->makeStudent('29202921@seiei.ac.jp');
        $other = $this->makeStudent('29202920@seiei.ac.jp');

        $myPlan = $this->makePlan($me, '自分のプラン');
        $othersPlan = $this->makePlan($other, '他人のプラン');

        $folder = \App\Models\Folder::create([
            'user_id' => $me->id,
            'name' => 'テストフォルダ',
            'is_private' => false,
            'order' => 1,
        ]);
        $folder->plans()->syncWithoutDetaching([$myPlan->id, $othersPlan->id]);

        $token = $me->createToken('test')->plainTextToken;

        $response = $this->getJson("/api/folders/{$folder->id}", [
            'Authorization' => "Bearer {$token}",
        ]);

        $response->assertStatus(200);

        $plans = collect($response->json('plans'));

        $mine = $plans->firstWhere('id', $myPlan->id);
        $theirs = $plans->firstWhere('id', $othersPlan->id);

        $this->assertNotNull($mine);
        $this->assertNotNull($theirs);

        $this->assertTrue($mine['is_owner']);
        $this->assertTrue($mine['can_delete']);
        $this->assertFalse($theirs['is_owner']);
        $this->assertFalse($theirs['can_delete']);
    }
}
