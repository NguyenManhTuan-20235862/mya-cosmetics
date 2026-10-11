<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AccountService
{
    public function changeOwnPasswordHash(User $actor, string $currentPassword, string $hashedPassword): User
    {
        return DB::transaction(function () use ($actor, $currentPassword, $hashedPassword) {
            $user = User::lockForUpdate()->findOrFail($actor->id);
            abort_unless($user->isBackoffice(), 403);
            if (!Hash::check($currentPassword, $user->password)) {
                throw ValidationException::withMessages(['data.currentPassword' => 'Mật khẩu hiện tại không chính xác.']);
            }
            // Filament validates plaintext then creates this hash server-side.
            if (!Hash::isHashed($hashedPassword)) { throw new \LogicException('A server-generated password hash is required.'); }
            $user->forceFill(['password' => $hashedPassword, 'remember_token' => null])->save();
            $user->tokens()->delete();
            app(AuditService::class)->record($user, 'account.password_changed', $user, ['fields' => ['password']]);
            return $user;
        });
    }

    public function saveEmployee(User $actor, array $input, ?User $employee = null): User
    {
        return DB::transaction(function () use ($actor, $input, $employee) {
            // All employee changes take the same admin-row locks before reading actor/target.
            User::where('role', 'admin')->orderBy('id')->lockForUpdate()->get();
            $actor = User::findOrFail($actor->id);
            abort_unless($actor->isAdmin(), 403, 'Chỉ chủ shop được quản lý nhân viên.');
            if (!Hash::check((string) ($input['current_password'] ?? ''), $actor->password)) {
                throw ValidationException::withMessages(['current_password' => 'Mật khẩu hiện tại không chính xác.']);
            }
            $target = $employee ? User::lockForUpdate()->findOrFail($employee->id) : new User();
            if ($target->exists) { abort_unless(in_array($target->role, ['admin', 'staff'], true), 403); }
            if (is_string($input['name'] ?? null)) { $input['name'] = trim($input['name']); }
            if (is_string($input['email'] ?? null)) { $input['email'] = mb_strtolower(trim($input['email'])); }
            $data = Validator::make($input, [
                'name' => ['required', 'string', 'max:255'],
                'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($target->id)],
                'role' => ['required', Rule::in(['admin', 'staff'])],
                'is_active' => ['required', 'boolean'],
                'password' => [$target->exists ? 'nullable' : 'required', 'string', 'min:12', 'max:72', 'confirmed',
                    function ($attribute, $value, $fail) { if (is_string($value) && strlen($value) > 72) { $fail('Mật khẩu quá dài.'); } }],
            ])->validate();
            $wasAdmin = $target->exists && $target->isAdmin();
            if ($wasAdmin && ($data['role'] !== 'admin' || !$data['is_active']) &&
                User::where('role', 'admin')->where('is_active', true)->where('id', '<>', $target->id)->count() === 0) {
                throw ValidationException::withMessages(['role' => 'Phải giữ ít nhất một chủ shop đang hoạt động.']);
            }
            $oldAccess = ['role' => $target->role, 'is_active' => (bool) $target->is_active];
            $changedPassword = filled($data['password'] ?? null);
            $target->fill(['name' => $data['name'], 'email' => $data['email']]);
            $target->forceFill(['role' => $data['role'], 'is_active' => $data['is_active']]);
            if ($changedPassword) { $target->password = $data['password']; }
            $created = !$target->exists;
            $revoke = !$created && ($changedPassword || $oldAccess['role'] !== $target->role ||
                $oldAccess['is_active'] !== (bool) $target->is_active);
            if ($revoke) { $target->remember_token = null; }
            $target->save();
            if ($revoke) { $target->tokens()->delete(); }
            app(AuditService::class)->record($actor, $created ? 'account.created' : 'account.updated', $target, [
                'role' => ['before' => $oldAccess['role'], 'after' => $target->role],
                'is_active' => ['before' => $oldAccess['is_active'], 'after' => (bool) $target->is_active],
                'fields' => $changedPassword ? ['profile', 'access', 'password'] : ['profile', 'access'],
            ]);
            return $target;
        });
    }
}
