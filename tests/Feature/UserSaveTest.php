<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\User;
use App\Services\UserService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Exceptions\RoleDoesNotExist;
use Tests\TestCase;

class UserSaveTest extends TestCase
{
    use RefreshDatabase;

    public function test_failed_role_assignment_rolls_back_user_changes(): void
    {
        $company = Company::factory()->create();
        $actor = User::factory()->for($company)->create();
        $this->actingAs($actor);
        $user = User::factory()->for($company)->create(['name' => 'Original'])->refresh();
        $service = app(UserService::class);
        $data = ['roles' => ['missing-role'], 'name' => 'Changed'];

        try {
            $service->update($user, $data);
            $this->fail('Expected a missing role error.');
        } catch (RoleDoesNotExist) {
            $this->assertSame('Original', $user->fresh()->name);
        }

        try {
            $service->create($data + ['email' => 'rollback@example.test', 'password' => 'test-password']);
            $this->fail('Expected a missing role error.');
        } catch (RoleDoesNotExist) {
            $this->assertDatabaseMissing('users', ['email' => 'rollback@example.test']);
        }
    }
}
