<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        DB::statement("alter table store_reconciliation_runs alter column run_day drop not null, add column kind varchar(16) not null default 'NIGHTLY'");
        DB::statement("alter table store_reconciliation_runs add constraint store_reconciliation_kind_check check ((kind='NIGHTLY' and run_day is not null) or (kind='ON_DEMAND' and run_day is null))");
    }
    public function down(): void
    {
        if (DB::table('store_reconciliation_runs')->whereNull('run_day')->exists()) {
            throw new RuntimeException('Cannot roll back while retained on-demand reconciliation evidence exists');
        }
        DB::statement("alter table store_reconciliation_runs drop constraint store_reconciliation_kind_check, drop column kind, alter column run_day set not null");
    }
};
