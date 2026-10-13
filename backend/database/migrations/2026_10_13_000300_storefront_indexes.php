<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up():void {
        Schema::table('contact_requests',fn(Blueprint $t)=>$t->foreign('contact_id')->references('id')->on('contact_messages')->restrictOnDelete());
        Schema::table('guest_order_access',fn(Blueprint $t)=>$t->index('expires_at'));
        Schema::table('carts',fn(Blueprint $t)=>$t->index('updated_at'));
    }
    public function down():void {
        Schema::table('contact_requests',fn(Blueprint $t)=>$t->dropForeign(['contact_id']));
        Schema::table('guest_order_access',fn(Blueprint $t)=>$t->dropIndex(['expires_at']));
        Schema::table('carts',fn(Blueprint $t)=>$t->dropIndex(['updated_at']));
    }
};
