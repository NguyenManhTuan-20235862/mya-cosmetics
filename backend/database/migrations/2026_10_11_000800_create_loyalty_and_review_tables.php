<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('loyalty_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->integer('points');
            $table->string('reason', 40);
            $table->foreignUuid('order_id')->nullable()->constrained()->restrictOnDelete();
            $table->timestampTz('created_at')->useCurrent();
            $table->index(['user_id','created_at']);
            $table->index('order_id');
        });
        DB::statement("ALTER TABLE loyalty_transactions ADD CONSTRAINT loyalty_values_check CHECK (points <> 0 AND reason IN ('order_completed','redeem','review','adjust') AND (reason <> 'redeem' OR points < 0) AND (reason NOT IN ('order_completed','review') OR points > 0) AND (reason NOT IN ('order_completed','redeem') OR order_id IS NOT NULL)), ADD CONSTRAINT loyalty_order_user_fk FOREIGN KEY (order_id,user_id) REFERENCES orders(id,user_id) ON DELETE RESTRICT");

        Schema::create('reviews', function (Blueprint $table) {
            $table->uuid('id')->primary()->default(DB::raw('gen_random_uuid()'));
            $table->foreignUuid('product_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->uuid('order_id')->index();
            $table->uuid('order_item_id')->index();
            $table->smallInteger('rating');
            $table->text('content')->nullable();
            $table->boolean('is_approved')->default(false);
            $table->text('admin_reply')->nullable();
            $table->timestampsTz();
            $table->unique(['product_id','user_id','order_id']);
            $table->index('user_id');
        });
        DB::statement("ALTER TABLE reviews ADD COLUMN image_paths TEXT[] NOT NULL DEFAULT '{}', ADD CONSTRAINT reviews_rating_check CHECK (rating BETWEEN 1 AND 5), ADD CONSTRAINT reviews_order_user_fk FOREIGN KEY (order_id,user_id) REFERENCES orders(id,user_id) ON DELETE RESTRICT, ADD CONSTRAINT reviews_purchase_product_fk FOREIGN KEY (order_item_id,order_id,product_id) REFERENCES order_items(id,order_id,product_id) ON DELETE RESTRICT");
        DB::statement('CREATE INDEX reviews_approved_product_idx ON reviews (product_id) WHERE is_approved');
        DB::unprepared(<<<'SQL'
CREATE FUNCTION validate_review_delivery() RETURNS trigger LANGUAGE plpgsql AS $$
DECLARE purchase_status text;
BEGIN
    IF TG_OP = 'INSERT' OR NEW.order_id IS DISTINCT FROM OLD.order_id
       OR NEW.order_item_id IS DISTINCT FROM OLD.order_item_id
       OR NEW.user_id IS DISTINCT FROM OLD.user_id OR NEW.product_id IS DISTINCT FROM OLD.product_id THEN
        SELECT status INTO purchase_status FROM orders WHERE id=NEW.order_id FOR SHARE;
        IF purchase_status IS DISTINCT FROM 'delivered' THEN
            RAISE EXCEPTION 'Review requires a delivered purchase' USING ERRCODE='23514';
        END IF;
    END IF;
    RETURN NEW;
END;
$$;
CREATE TRIGGER reviews_delivery_guard BEFORE INSERT OR UPDATE ON reviews
FOR EACH ROW EXECUTE FUNCTION validate_review_delivery();
SQL);
        // Derive ratings from approved reviews instead of maintaining stale counters.
        DB::statement('CREATE VIEW product_review_stats AS SELECT p.id AS product_id, COALESCE(round(AVG(r.rating),2),0)::numeric(3,2) AS rating_avg, COUNT(r.id)::integer AS rating_count FROM products p LEFT JOIN reviews r ON r.product_id=p.id AND r.is_approved GROUP BY p.id');
    }

    public function down(): void
    {
        DB::statement('DROP VIEW IF EXISTS product_review_stats');
        Schema::dropIfExists('reviews');
        DB::statement('DROP FUNCTION IF EXISTS validate_review_delivery()');
        Schema::dropIfExists('loyalty_transactions');
    }
};

