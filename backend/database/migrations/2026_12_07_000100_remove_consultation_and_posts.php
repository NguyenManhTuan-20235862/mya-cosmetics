<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        DB::table('audit_logs')->whereIn('entity', ['contact_messages', 'posts'])->delete();

        Schema::drop('contact_requests');
        Schema::drop('contact_messages');
        Schema::drop('posts');
    }

    public function down(): void
    {
        throw new LogicException('Restore the retired feature tables and their audit entries from backup before rolling back.');
    }
};
