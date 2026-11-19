<?php
namespace Database\Seeders;
use App\Models\User;
use Illuminate\Database\Seeder;
class DatabaseSeeder extends Seeder {
    public function run(): void {
        if (!app()->environment('local')) { throw new \RuntimeException('Dev admin seeder only runs in local environment.'); }
        $email = config('admin.email'); $password = config('admin.password');
        if (!$email || strlen((string) $password) < 12) { throw new \RuntimeException('Set ADMIN_EMAIL and ADMIN_PASSWORD (at least 12 characters).'); }
        $admin = User::firstOrNew(['email' => $email]);
        if (!$admin->exists) {
            $admin->forceFill(['name' => config('admin.name'), 'password' => $password, 'role' => 'admin', 'is_active' => true])->save();
        }
        $this->call(CategorySeeder::class);
    }
}
