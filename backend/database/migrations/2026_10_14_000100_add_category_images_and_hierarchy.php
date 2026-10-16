<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB,Schema};

return new class extends Migration {
    public function up(): void {
        if(DB::table('categories as c')->join('categories as p','p.id','=','c.parent_id')->whereNotNull('p.parent_id')->exists())
            throw new RuntimeException('Có danh mục vượt hai cấp. Hãy điều chỉnh danh mục cha trước khi chạy migration; dữ liệu chưa bị thay đổi.');
        Schema::table('categories',function(Blueprint $table){
            $table->string('image_path',1024)->nullable();
            $table->string('image_alt',255)->nullable();
            $table->dropForeign(['parent_id']);
            $table->foreign('parent_id')->references('id')->on('categories')->restrictOnDelete();
        });
        // Enforce the same two-level rule for imports and concurrent edits, not only Filament forms.
        DB::unprepared(<<<'SQL'
CREATE FUNCTION enforce_category_two_levels() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    PERFORM pg_advisory_xact_lock(631452, 1);
    IF NEW.parent_id IS NOT NULL AND (
        EXISTS (SELECT 1 FROM categories WHERE id = NEW.parent_id AND parent_id IS NOT NULL)
        OR EXISTS (SELECT 1 FROM categories WHERE parent_id = NEW.id)
    ) THEN
        RAISE EXCEPTION 'Danh mục chỉ hỗ trợ hai cấp cha/con.' USING ERRCODE = '23514', CONSTRAINT = 'categories_two_levels';
    END IF;
    RETURN NEW;
END;
$$;
CREATE TRIGGER categories_two_levels BEFORE INSERT OR UPDATE OF parent_id ON categories
FOR EACH ROW EXECUTE FUNCTION enforce_category_two_levels();
SQL);
    }
    public function down(): void {
        DB::unprepared('DROP TRIGGER IF EXISTS categories_two_levels ON categories; DROP FUNCTION IF EXISTS enforce_category_two_levels();');
        Schema::table('categories',function(Blueprint $table){
            $table->dropForeign(['parent_id']);
            $table->foreign('parent_id')->references('id')->on('categories')->nullOnDelete();
            $table->dropColumn(['image_path','image_alt']);
        });
    }
};
