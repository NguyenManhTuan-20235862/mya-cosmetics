<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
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
            -- A frozen legacy order is SELECT-only for the runtime role. Do not grant
            -- UPDATE just to acquire a row lock. Serialize with owner lock/unlock.
            PERFORM pg_advisory_xact_lock_shared(164, 2);
            IF has_table_privilege('public.orders', 'UPDATE') THEN
                SELECT status INTO purchase_status FROM public.orders WHERE id=NEW.order_id FOR SHARE;
            ELSE
                SELECT status INTO purchase_status FROM public.orders WHERE id=NEW.order_id;
            END IF;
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
};
