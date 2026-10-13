<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
return new class extends Migration {
    public function up():void {
        // A trigger avoids declaring unaccent IMMUTABLE when its dictionary can change.
        DB::statement("CREATE FUNCTION shop_search_names() RETURNS trigger LANGUAGE plpgsql AS \$\$ BEGIN NEW.search_name := lower(unaccent(NEW.name)); RETURN NEW; END \$\$");
        foreach(['products','brands','product_variants'] as $table){
            DB::statement("ALTER TABLE $table ADD COLUMN search_name text NOT NULL DEFAULT ''");
            DB::statement("CREATE TRIGGER {$table}_search_names BEFORE INSERT OR UPDATE OF name ON $table FOR EACH ROW EXECUTE FUNCTION shop_search_names()");
            DB::statement("UPDATE $table SET search_name=lower(unaccent(name))");
            DB::statement("CREATE INDEX {$table}_search_name_gin ON $table USING GIN (search_name gin_trgm_ops)");
        }
        DB::statement("ALTER TABLE product_variants ADD COLUMN search_sku text NOT NULL DEFAULT ''");
        DB::statement("CREATE FUNCTION shop_search_skus() RETURNS trigger LANGUAGE plpgsql AS \$\$ BEGIN NEW.search_sku := lower(unaccent(NEW.sku)); RETURN NEW; END \$\$");
        DB::statement("CREATE TRIGGER variants_search_skus BEFORE INSERT OR UPDATE OF sku ON product_variants FOR EACH ROW EXECUTE FUNCTION shop_search_skus()");
        DB::statement("UPDATE product_variants SET search_sku=lower(unaccent(sku))");
        DB::statement("CREATE INDEX variants_search_sku_gin ON product_variants USING GIN (search_sku gin_trgm_ops)");
    }
    public function down():void {
        DB::statement('DROP TRIGGER variants_search_skus ON product_variants');DB::statement('DROP FUNCTION shop_search_skus()');
        DB::statement('ALTER TABLE product_variants DROP COLUMN search_sku');
        foreach(['products','brands','product_variants'] as $table){DB::statement("DROP TRIGGER {$table}_search_names ON $table");DB::statement("ALTER TABLE $table DROP COLUMN search_name");}
        DB::statement('DROP FUNCTION shop_search_names()');
    }
};
