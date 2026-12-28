<?php

namespace App\Console\Commands\Platform;

use App\Access\SystemPermissions;
use App\Models\Platform\PlatformUser;
use App\Platform\Activity;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * Creates a system admin or system staff login. The password is asked for, never typed
 * in the command, so it does not end up in the shell history.
 *
 *   platform:user-create you@example.com --name="Your Name" --role=admin
 *   platform:user-create help@example.com --name="Support" --permission=platform.payments.view
 */
class CreatePlatformUser extends Command
{
    protected $signature = 'platform:user-create
        {email : Login email}
        {--name= : Full name}
        {--role=staff : admin (everything) or staff (only the permissions given)}
        {--permission=* : For staff; one of the platform.* names}';

    protected $description = 'Create a system admin or system staff account';

    public function handle(Activity $activity): int
    {
        $data = [
            'name' => $this->option('name'),
            'email' => strtolower(trim((string) $this->argument('email'))),
            'role' => $this->option('role'),
            'permissions' => (array) $this->option('permission'),
        ];
        $rules = [
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:191|unique:'.PlatformUser::class.',email',
            'role' => 'required|in:admin,staff',
            'permissions.*' => 'in:'.implode(',', SystemPermissions::staffNames()),
        ];
        if (! $this->passes($data, $rules)) {
            return self::FAILURE;
        }

        $data['password'] = $this->secret('Password (at least 10 characters)');
        $data['password_confirmation'] = $this->secret('Same password again');
        if (! $this->passes($data, ['password' => 'required|string|min:10|max:72|confirmed'])) {
            return self::FAILURE;
        }

        DB::connection('platform')->transaction(function () use ($data, $activity) {
            $user = (new PlatformUser)->forceFill([
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => $data['password'],
                'role' => $data['role'],
                'permissions' => $data['role'] === 'staff' ? $data['permissions'] : [],
                'is_active' => true,
            ]);
            $user->save();
            $activity->record('system.created', null, $user->email, new: $user->only(['name', 'role', 'permissions']));
        });
        $this->info("System {$data['role']} {$data['email']} created.");

        return self::SUCCESS;
    }

    private function passes(array $data, array $rules): bool
    {
        $errors = Validator::make($data, $rules)->errors()->all();
        foreach ($errors as $error) {
            $this->error($error);
        }

        return $errors === [];
    }
}
