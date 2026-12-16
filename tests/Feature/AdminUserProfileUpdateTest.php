<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\UserProfileImage;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use RuntimeException;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AdminUserProfileUpdateTest extends TestCase
{
    use DatabaseTransactions;

    public function test_image_only_update_preserves_the_password_and_protected_fields(): void
    {
        $oldImage = UserProfileImage::store(UploadedFile::fake()->image('original.png'));
        $user = User::factory()->create(['status' => 1, 'image' => $oldImage]);
        $user->assignRole(Role::findOrCreate('Admin', 'admin'));
        $password = $user->password;

        try {
            $this->actingAs($user, 'admin')->post(route('users.update'), [
                'hidden_id' => $user->id,
                'password' => '',
                'password_confirmation' => '',
                'status' => 0,
                'roles' => [],
                'image' => UploadedFile::fake()->image('updated.png', 40, 40),
            ])->assertRedirect(route('users.index'))->assertSessionHasNoErrors();

            $user->refresh();
            $this->assertSame($password, $user->password);
            $this->assertEquals(1, $user->status);
            $this->assertTrue($user->hasRole('Admin'));
            $this->assertNotSame($oldImage, $user->image);
            $this->assertFileDoesNotExist(public_path(substr($oldImage, strlen('public/'))));
            $this->withoutMiddleware()->get('/'.$user->image)->assertOk()->assertHeader('Content-Type', 'image/webp');
        } finally {
            UserProfileImage::discard($oldImage);
            UserProfileImage::discard($user->fresh()->image);
        }
    }

    public function test_failed_database_update_keeps_the_previous_file_and_discards_the_upload(): void
    {
        $oldImage = UserProfileImage::store(UploadedFile::fake()->image('original.png'));
        $user = User::factory()->create(['status' => 1, 'image' => $oldImage]);
        $user->assignRole(Role::findOrCreate('Admin', 'admin'));
        $staged = null;

        User::updating(function (User $updated) use ($user, &$staged) {
            if ($updated->is($user)) {
                $staged = $updated->image;
                throw new RuntimeException('Profile database write failed');
            }
        });

        try {
            $this->withoutExceptionHandling()->actingAs($user, 'admin')->post(route('users.update'), [
                'hidden_id' => $user->id,
                'image' => UploadedFile::fake()->image('updated.png', 40, 40),
            ]);
            $this->fail('The database error should propagate.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Profile database write failed', $exception->getMessage());
            $this->assertSame($oldImage, $user->fresh()->image);
            $this->assertFileExists(public_path(substr($oldImage, strlen('public/'))));
            $this->assertNotNull($staged);
            $this->assertFileDoesNotExist(public_path(substr($staged, strlen('public/'))));
        } finally {
            UserProfileImage::discard($oldImage);
            if ($staged !== null) {
                UserProfileImage::discard($staged);
            }
        }
    }
}
