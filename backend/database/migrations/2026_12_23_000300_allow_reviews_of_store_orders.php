<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        DB::statement('ALTER TABLE reviews ALTER COLUMN order_id DROP NOT NULL, ALTER COLUMN order_item_id DROP NOT NULL,
            ADD COLUMN store_order_id uuid REFERENCES store_checkout_requests(origin_order_id) ON DELETE RESTRICT,
            ADD CONSTRAINT reviews_one_purchase_check CHECK ((order_id IS NOT NULL AND order_item_id IS NOT NULL AND store_order_id IS NULL)
                OR (order_id IS NULL AND order_item_id IS NULL AND store_order_id IS NOT NULL))');
        DB::statement('CREATE UNIQUE INDEX reviews_store_order_unique ON reviews (store_order_id, user_id, product_id) WHERE store_order_id IS NOT NULL');
        DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION validate_review_delivery() RETURNS trigger LANGUAGE plpgsql AS $$
DECLARE purchase_status text;
BEGIN
    IF TG_OP = 'INSERT' OR NEW.order_id IS DISTINCT FROM OLD.order_id
       OR NEW.order_item_id IS DISTINCT FROM OLD.order_item_id OR NEW.store_order_id IS DISTINCT FROM OLD.store_order_id
       OR NEW.user_id IS DISTINCT FROM OLD.user_id OR NEW.product_id IS DISTINCT FROM OLD.product_id THEN
        IF NEW.store_order_id IS NOT NULL THEN
            PERFORM 1 FROM store_checkout_requests c JOIN store_order_projections p ON p.origin_order_id = c.origin_order_id::text
                WHERE c.origin_order_id = NEW.store_order_id AND c.user_id = NEW.user_id AND c.state = 'CONFIRMED'
                  AND p.web_status = 'DELIVERED' AND c.local_snapshot->'items' @> jsonb_build_array(jsonb_build_object('product_id', NEW.product_id))
                FOR SHARE;
            IF NOT FOUND THEN
                RAISE EXCEPTION 'Review requires a delivered purchase' USING ERRCODE='23514';
            END IF;
        ELSE
            SELECT status INTO purchase_status FROM orders WHERE id=NEW.order_id FOR SHARE;
            IF purchase_status IS DISTINCT FROM 'delivered' THEN
                RAISE EXCEPTION 'Review requires a delivered purchase' USING ERRCODE='23514';
            END IF;
        END IF;
    END IF;
    RETURN NEW;
END;
$$;
SQL);
    }

    public function down(): void
    {
        if (DB::table('reviews')->whereNotNull('store_order_id')->exists()) {
            throw new RuntimeException('Cannot discard reviews of Store orders');
        }
        DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION validate_review_delivery() RETURNS trigger LANGUAGE plpgsql AS $$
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
SQL);
        DB::statement('ALTER TABLE reviews DROP CONSTRAINT reviews_one_purchase_check, DROP COLUMN store_order_id,
            ALTER COLUMN order_id SET NOT NULL, ALTER COLUMN order_item_id SET NOT NULL');
    }
};
