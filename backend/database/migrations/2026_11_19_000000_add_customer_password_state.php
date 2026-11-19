<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        DB::statement("ALTER TABLE users ALTER COLUMN password DROP NOT NULL,
            ADD password_status varchar(7) NOT NULL DEFAULT 'unknown',
            ADD local_password_set_at timestamptz,
            ADD auth_version bigint NOT NULL DEFAULT 1 CHECK (auth_version > 0)");
        // A password change/reset audit is positive evidence. A social link alone proves no history.
        DB::statement("UPDATE users SET password_status = 'set' WHERE role <> 'customer'
            OR EXISTS (SELECT 1 FROM audit_logs a WHERE a.entity = 'users'
                AND a.entity_id::text = users.id::text AND a.action IN ('account.password_changed','account.password_reset'))");
        DB::statement("ALTER TABLE users ADD CONSTRAINT users_password_state_check CHECK (
            (password_status = 'set' AND password IS NOT NULL)
            OR (password_status = 'unknown' AND password IS NOT NULL AND local_password_set_at IS NULL)
            OR (password_status = 'unset' AND role = 'customer' AND password IS NULL AND local_password_set_at IS NULL))");
    }

    public function down(): void
    {
        // SET NOT NULL deliberately fails atomically if passwordless users exist.
        DB::statement('ALTER TABLE users ALTER COLUMN password SET NOT NULL,
            DROP CONSTRAINT users_password_state_check, DROP password_status, DROP auth_version, DROP local_password_set_at');
    }
};
