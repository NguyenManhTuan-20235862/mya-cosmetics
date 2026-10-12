--
-- PostgreSQL database dump
--

\restrict o1xqQ4cXeNFbSpXj5f8Mu8ybSmDpGymdoxYZZFRQQsFnraxzd1ckSUgKC6RiPmD

-- Dumped from database version 16.10
-- Dumped by pg_dump version 16.10

SET statement_timeout = 0;
SET lock_timeout = 0;
SET idle_in_transaction_session_timeout = 0;
SET client_encoding = 'UTF8';
SET standard_conforming_strings = on;
SELECT pg_catalog.set_config('search_path', '', false);
SET check_function_bodies = false;
SET xmloption = content;
SET client_min_messages = warning;
SET row_security = off;

--
-- Name: citext; Type: EXTENSION; Schema: -; Owner: -
--

CREATE EXTENSION IF NOT EXISTS citext WITH SCHEMA public;


--
-- Name: EXTENSION citext; Type: COMMENT; Schema: -; Owner: -
--

COMMENT ON EXTENSION citext IS 'data type for case-insensitive character strings';


--
-- Name: pg_trgm; Type: EXTENSION; Schema: -; Owner: -
--

CREATE EXTENSION IF NOT EXISTS pg_trgm WITH SCHEMA public;


--
-- Name: EXTENSION pg_trgm; Type: COMMENT; Schema: -; Owner: -
--

COMMENT ON EXTENSION pg_trgm IS 'text similarity measurement and index searching based on trigrams';


--
-- Name: validate_review_delivery(); Type: FUNCTION; Schema: public; Owner: -
--

CREATE FUNCTION public.validate_review_delivery() RETURNS trigger
    LANGUAGE plpgsql
    AS $$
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


SET default_tablespace = '';

SET default_table_access_method = heap;

--
-- Name: addresses; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.addresses (
    id uuid DEFAULT gen_random_uuid() NOT NULL,
    user_id bigint NOT NULL,
    label character varying(50),
    receiver_name character varying(150) NOT NULL,
    phone character varying(20) NOT NULL,
    province character varying(100) NOT NULL,
    district character varying(100),
    ward character varying(100) NOT NULL,
    street character varying(255) NOT NULL,
    is_default boolean DEFAULT false NOT NULL,
    created_at timestamp(0) with time zone,
    updated_at timestamp(0) with time zone,
    CONSTRAINT addresses_content_check CHECK (((btrim((receiver_name)::text) <> ''::text) AND (btrim((phone)::text) <> ''::text) AND (btrim((province)::text) <> ''::text) AND (btrim((ward)::text) <> ''::text) AND (btrim((street)::text) <> ''::text) AND ((district IS NULL) OR (btrim((district)::text) <> ''::text))))
);


--
-- Name: audit_logs; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.audit_logs (
    id bigint NOT NULL,
    user_id bigint,
    action character varying(60) NOT NULL,
    entity character varying(60) NOT NULL,
    entity_id character varying(80) NOT NULL,
    changes jsonb,
    ip_address inet,
    created_at timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL
);


--
-- Name: audit_logs_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.audit_logs_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: audit_logs_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.audit_logs_id_seq OWNED BY public.audit_logs.id;


--
-- Name: banners; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.banners (
    id bigint NOT NULL,
    title character varying(200),
    image_path character varying(1024) NOT NULL,
    link_url text,
    "position" character varying(40) DEFAULT 'home_hero'::character varying NOT NULL,
    sort_order integer DEFAULT 0 NOT NULL,
    starts_at timestamp(0) with time zone,
    ends_at timestamp(0) with time zone,
    is_active boolean DEFAULT true NOT NULL,
    created_at timestamp(0) with time zone,
    updated_at timestamp(0) with time zone,
    CONSTRAINT banners_values_check CHECK (((sort_order >= 0) AND ((starts_at IS NULL) OR (ends_at IS NULL) OR (ends_at >= starts_at))))
);


--
-- Name: banners_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.banners_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: banners_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.banners_id_seq OWNED BY public.banners.id;


--
-- Name: brands; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.brands (
    id bigint NOT NULL,
    name character varying(150) NOT NULL,
    slug character varying(160) NOT NULL,
    logo_path character varying(1024),
    country character varying(80),
    description text,
    is_active boolean DEFAULT true NOT NULL,
    created_at timestamp(0) with time zone,
    updated_at timestamp(0) with time zone
);


--
-- Name: brands_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.brands_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: brands_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.brands_id_seq OWNED BY public.brands.id;


--
-- Name: cart_items; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.cart_items (
    id uuid DEFAULT gen_random_uuid() NOT NULL,
    cart_id uuid NOT NULL,
    variant_id uuid NOT NULL,
    quantity integer NOT NULL,
    created_at timestamp(0) with time zone,
    updated_at timestamp(0) with time zone,
    CONSTRAINT cart_items_qty_check CHECK ((quantity > 0))
);


--
-- Name: carts; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.carts (
    id uuid DEFAULT gen_random_uuid() NOT NULL,
    user_id bigint,
    session_id character varying(64),
    created_at timestamp(0) with time zone,
    updated_at timestamp(0) with time zone,
    CONSTRAINT carts_owner_check CHECK (((user_id IS NOT NULL) <> (session_id IS NOT NULL))),
    CONSTRAINT carts_session_check CHECK (((session_id IS NULL) OR ((session_id)::text ~ '^[a-f0-9]{64}$'::text)))
);


--
-- Name: categories; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.categories (
    id bigint NOT NULL,
    parent_id bigint,
    name character varying(150) NOT NULL,
    slug character varying(160) NOT NULL,
    sort_order integer DEFAULT 0 NOT NULL,
    is_active boolean DEFAULT true NOT NULL,
    created_at timestamp(0) with time zone,
    updated_at timestamp(0) with time zone,
    CONSTRAINT categories_parent_check CHECK (((parent_id IS NULL) OR (parent_id <> id))),
    CONSTRAINT categories_sort_check CHECK ((sort_order >= 0))
);


--
-- Name: categories_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.categories_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: categories_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.categories_id_seq OWNED BY public.categories.id;


--
-- Name: contact_messages; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.contact_messages (
    id bigint NOT NULL,
    user_id bigint,
    product_id uuid,
    variant_id uuid,
    name character varying(150) NOT NULL,
    phone character varying(20),
    email character varying(255),
    message text NOT NULL,
    source character varying(30) DEFAULT 'website'::character varying NOT NULL,
    status character varying(20) DEFAULT 'new'::character varying NOT NULL,
    assigned_to bigint,
    handled_at timestamp(0) with time zone,
    internal_note text,
    created_at timestamp(0) with time zone,
    updated_at timestamp(0) with time zone,
    CONSTRAINT contacts_content_check CHECK (((btrim((name)::text) <> ''::text) AND (btrim(message) <> ''::text))),
    CONSTRAINT contacts_reachable_check CHECK (((NULLIF(btrim((phone)::text), ''::text) IS NOT NULL) OR (NULLIF(btrim((email)::text), ''::text) IS NOT NULL))),
    CONSTRAINT contacts_status_check CHECK (((status)::text = ANY ((ARRAY['new'::character varying, 'in_progress'::character varying, 'resolved'::character varying, 'closed'::character varying])::text[]))),
    CONSTRAINT contacts_variant_check CHECK (((variant_id IS NULL) OR (product_id IS NOT NULL)))
);


--
-- Name: contact_messages_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.contact_messages_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: contact_messages_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.contact_messages_id_seq OWNED BY public.contact_messages.id;


--
-- Name: coupon_usages; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.coupon_usages (
    id bigint NOT NULL,
    coupon_id bigint NOT NULL,
    user_id bigint,
    order_id uuid NOT NULL,
    used_at timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL
);


--
-- Name: coupon_usages_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.coupon_usages_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: coupon_usages_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.coupon_usages_id_seq OWNED BY public.coupon_usages.id;


--
-- Name: coupons; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.coupons (
    id bigint NOT NULL,
    code public.citext NOT NULL,
    type character varying(10) NOT NULL,
    value numeric(12,2) NOT NULL,
    max_discount numeric(12,0),
    min_order numeric(12,0) DEFAULT '0'::numeric NOT NULL,
    usage_limit integer,
    per_user_limit integer DEFAULT 1 NOT NULL,
    used_count integer DEFAULT 0 NOT NULL,
    starts_at timestamp(0) with time zone,
    ends_at timestamp(0) with time zone,
    is_active boolean DEFAULT true NOT NULL,
    created_at timestamp(0) with time zone,
    updated_at timestamp(0) with time zone,
    CONSTRAINT coupons_dates_check CHECK (((starts_at IS NULL) OR (ends_at IS NULL) OR (ends_at >= starts_at))),
    CONSTRAINT coupons_values_check CHECK (((btrim((code)::text) <> ''::text) AND ((type)::text = ANY ((ARRAY['percent'::character varying, 'fixed'::character varying])::text[])) AND (value > (0)::numeric) AND (((type)::text <> 'percent'::text) OR (value <= (100)::numeric)) AND (((type)::text <> 'fixed'::text) OR (value = trunc(value))) AND (min_order >= (0)::numeric) AND ((max_discount IS NULL) OR (max_discount >= (0)::numeric)) AND ((usage_limit IS NULL) OR (usage_limit > 0)) AND (per_user_limit > 0) AND (used_count >= 0) AND ((usage_limit IS NULL) OR (used_count <= usage_limit))))
);


--
-- Name: coupons_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.coupons_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: coupons_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.coupons_id_seq OWNED BY public.coupons.id;


--
-- Name: failed_jobs; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.failed_jobs (
    id bigint NOT NULL,
    uuid character varying(255) NOT NULL,
    connection text NOT NULL,
    queue text NOT NULL,
    payload text NOT NULL,
    exception text NOT NULL,
    failed_at timestamp(0) without time zone DEFAULT CURRENT_TIMESTAMP NOT NULL
);


--
-- Name: failed_jobs_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.failed_jobs_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: failed_jobs_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.failed_jobs_id_seq OWNED BY public.failed_jobs.id;


--
-- Name: inventory_batches; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.inventory_batches (
    id uuid DEFAULT gen_random_uuid() NOT NULL,
    variant_id uuid NOT NULL,
    batch_code character varying(80) NOT NULL,
    quantity integer DEFAULT 0 NOT NULL,
    mfg_date date,
    expiry_date date NOT NULL,
    import_price numeric(12,0),
    received_at timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    created_at timestamp(0) with time zone,
    updated_at timestamp(0) with time zone,
    CONSTRAINT batches_values_check CHECK (((quantity >= 0) AND ((import_price IS NULL) OR (import_price >= (0)::numeric)) AND ((mfg_date IS NULL) OR (expiry_date >= mfg_date))))
);


--
-- Name: inventory_movements; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.inventory_movements (
    id bigint NOT NULL,
    batch_id uuid NOT NULL,
    change_qty integer NOT NULL,
    reason character varying(30) NOT NULL,
    note text,
    created_by bigint,
    created_at timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    order_id uuid,
    operation_key character varying(160) NOT NULL,
    CONSTRAINT movements_qty_check CHECK (((change_qty <> 0) AND (((reason)::text <> ALL ((ARRAY['import'::character varying, 'return'::character varying])::text[])) OR (change_qty > 0)) AND (((reason)::text <> ALL ((ARRAY['export'::character varying, 'sale'::character varying, 'damaged'::character varying])::text[])) OR (change_qty < 0)))),
    CONSTRAINT movements_reason_check CHECK (((reason)::text = ANY ((ARRAY['import'::character varying, 'export'::character varying, 'sale'::character varying, 'return'::character varying, 'damaged'::character varying, 'adjust'::character varying])::text[]))),
    CONSTRAINT movements_sale_order_check CHECK ((((reason)::text <> 'sale'::text) OR (order_id IS NOT NULL)))
);


--
-- Name: inventory_movements_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.inventory_movements_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: inventory_movements_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.inventory_movements_id_seq OWNED BY public.inventory_movements.id;


--
-- Name: loyalty_transactions; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.loyalty_transactions (
    id bigint NOT NULL,
    user_id bigint NOT NULL,
    points integer NOT NULL,
    reason character varying(40) NOT NULL,
    order_id uuid,
    created_at timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    CONSTRAINT loyalty_values_check CHECK (((points <> 0) AND ((reason)::text = ANY ((ARRAY['order_completed'::character varying, 'redeem'::character varying, 'review'::character varying, 'adjust'::character varying])::text[])) AND (((reason)::text <> 'redeem'::text) OR (points < 0)) AND (((reason)::text <> ALL ((ARRAY['order_completed'::character varying, 'review'::character varying])::text[])) OR (points > 0)) AND (((reason)::text <> ALL ((ARRAY['order_completed'::character varying, 'redeem'::character varying])::text[])) OR (order_id IS NOT NULL))))
);


--
-- Name: loyalty_transactions_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.loyalty_transactions_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: loyalty_transactions_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.loyalty_transactions_id_seq OWNED BY public.loyalty_transactions.id;


--
-- Name: migrations; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.migrations (
    id integer NOT NULL,
    migration character varying(255) NOT NULL,
    batch integer NOT NULL
);


--
-- Name: migrations_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.migrations_id_seq
    AS integer
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: migrations_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.migrations_id_seq OWNED BY public.migrations.id;


--
-- Name: order_items; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.order_items (
    id uuid DEFAULT gen_random_uuid() NOT NULL,
    order_id uuid NOT NULL,
    product_id uuid NOT NULL,
    variant_id uuid NOT NULL,
    batch_id uuid,
    product_name character varying(255) NOT NULL,
    variant_name character varying(150) NOT NULL,
    sku character varying(80) NOT NULL,
    image_path character varying(1024),
    unit_price numeric(12,0) NOT NULL,
    quantity integer NOT NULL,
    line_total numeric(12,0) GENERATED ALWAYS AS ((unit_price * (quantity)::numeric)) STORED NOT NULL,
    created_at timestamp(0) with time zone,
    updated_at timestamp(0) with time zone,
    CONSTRAINT order_items_values_check CHECK (((unit_price >= (0)::numeric) AND (quantity > 0) AND (btrim((product_name)::text) <> ''::text) AND (btrim((variant_name)::text) <> ''::text) AND (btrim((sku)::text) <> ''::text)))
);


--
-- Name: order_status_history; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.order_status_history (
    id bigint NOT NULL,
    order_id uuid NOT NULL,
    status character varying(20) NOT NULL,
    note text,
    changed_by bigint,
    created_at timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    CONSTRAINT order_history_status_check CHECK (((status)::text = ANY ((ARRAY['new'::character varying, 'confirmed'::character varying, 'packing'::character varying, 'shipping'::character varying, 'delivered'::character varying, 'cancelled'::character varying, 'returned'::character varying])::text[])))
);


--
-- Name: order_status_history_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.order_status_history_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: order_status_history_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.order_status_history_id_seq OWNED BY public.order_status_history.id;


--
-- Name: orders; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.orders (
    id uuid DEFAULT gen_random_uuid() NOT NULL,
    order_code character varying(30) NOT NULL,
    user_id bigint,
    coupon_id bigint,
    coupon_code character varying(50),
    status character varying(20) DEFAULT 'new'::character varying NOT NULL,
    receiver_name character varying(150) NOT NULL,
    receiver_phone character varying(20) NOT NULL,
    receiver_email character varying(255),
    shipping_address jsonb NOT NULL,
    customer_note text,
    subtotal numeric(12,0) NOT NULL,
    discount_amount numeric(12,0) DEFAULT '0'::numeric NOT NULL,
    shipping_fee numeric(12,0) DEFAULT '0'::numeric NOT NULL,
    points_used integer DEFAULT 0 NOT NULL,
    total numeric(12,0) NOT NULL,
    idempotency_key uuid NOT NULL,
    carrier character varying(50),
    tracking_code character varying(80),
    shipped_at timestamp(0) with time zone,
    delivered_at timestamp(0) with time zone,
    cancel_reason text,
    internal_note text,
    created_at timestamp(0) with time zone,
    updated_at timestamp(0) with time zone,
    CONSTRAINT orders_address_check CHECK (((jsonb_typeof(shipping_address) = 'object'::text) AND jsonb_exists_all(shipping_address, ARRAY['province'::text, 'ward'::text, 'street'::text]) AND (jsonb_typeof((shipping_address -> 'province'::text)) = 'string'::text) AND (btrim((shipping_address ->> 'province'::text)) <> ''::text) AND (jsonb_typeof((shipping_address -> 'ward'::text)) = 'string'::text) AND (btrim((shipping_address ->> 'ward'::text)) <> ''::text) AND (jsonb_typeof((shipping_address -> 'street'::text)) = 'string'::text) AND (btrim((shipping_address ->> 'street'::text)) <> ''::text) AND ((NOT jsonb_exists(shipping_address, 'district'::text)) OR ((shipping_address -> 'district'::text) = 'null'::jsonb) OR ((jsonb_typeof((shipping_address -> 'district'::text)) = 'string'::text) AND (btrim((shipping_address ->> 'district'::text)) <> ''::text))))),
    CONSTRAINT orders_content_check CHECK (((btrim((order_code)::text) <> ''::text) AND (btrim((receiver_name)::text) <> ''::text) AND (btrim((receiver_phone)::text) <> ''::text) AND ((coupon_id IS NULL) OR (NULLIF(btrim((coupon_code)::text), ''::text) IS NOT NULL)))),
    CONSTRAINT orders_money_check CHECK (((subtotal >= (0)::numeric) AND (discount_amount >= (0)::numeric) AND (discount_amount <= subtotal) AND (shipping_fee >= (0)::numeric) AND (points_used >= 0) AND (total = ((subtotal - discount_amount) + shipping_fee)) AND (total >= (0)::numeric))),
    CONSTRAINT orders_shipping_dates_check CHECK (((shipped_at IS NULL) OR (delivered_at IS NULL) OR (delivered_at >= shipped_at))),
    CONSTRAINT orders_status_check CHECK (((status)::text = ANY ((ARRAY['new'::character varying, 'confirmed'::character varying, 'packing'::character varying, 'shipping'::character varying, 'delivered'::character varying, 'cancelled'::character varying, 'returned'::character varying])::text[])))
);


--
-- Name: password_reset_tokens; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.password_reset_tokens (
    email character varying(255) NOT NULL,
    token character varying(255) NOT NULL,
    created_at timestamp(0) without time zone
);


--
-- Name: personal_access_tokens; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.personal_access_tokens (
    id bigint NOT NULL,
    tokenable_type character varying(255) NOT NULL,
    tokenable_id bigint NOT NULL,
    name character varying(255) NOT NULL,
    token character varying(64) NOT NULL,
    abilities text,
    last_used_at timestamp(0) without time zone,
    expires_at timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: personal_access_tokens_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.personal_access_tokens_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: personal_access_tokens_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.personal_access_tokens_id_seq OWNED BY public.personal_access_tokens.id;


--
-- Name: posts; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.posts (
    id uuid DEFAULT gen_random_uuid() NOT NULL,
    title character varying(280) NOT NULL,
    slug character varying(280) NOT NULL,
    excerpt text,
    content text NOT NULL,
    thumbnail_path character varying(1024),
    author_id bigint,
    is_published boolean DEFAULT false NOT NULL,
    published_at timestamp(0) with time zone,
    created_at timestamp(0) with time zone,
    updated_at timestamp(0) with time zone,
    CONSTRAINT posts_published_check CHECK (((NOT is_published) OR (published_at IS NOT NULL)))
);


--
-- Name: product_images; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.product_images (
    id uuid DEFAULT gen_random_uuid() NOT NULL,
    product_id uuid NOT NULL,
    variant_id uuid,
    storage_path character varying(1024) NOT NULL,
    alt_text character varying(255),
    sort_order integer DEFAULT 0 NOT NULL,
    created_at timestamp(0) with time zone,
    updated_at timestamp(0) with time zone,
    CONSTRAINT images_sort_check CHECK ((sort_order >= 0))
);


--
-- Name: products; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.products (
    id uuid DEFAULT gen_random_uuid() NOT NULL,
    brand_id bigint,
    category_id bigint,
    name character varying(255) NOT NULL,
    slug character varying(280) NOT NULL,
    short_desc character varying(500),
    description text,
    how_to_use text,
    ingredients_raw text,
    attributes jsonb DEFAULT '{}'::jsonb NOT NULL,
    origin_country character varying(80),
    cosmetic_reg_no character varying(100),
    is_active boolean DEFAULT true NOT NULL,
    is_featured boolean DEFAULT false NOT NULL,
    created_at timestamp(0) with time zone,
    updated_at timestamp(0) with time zone,
    skin_types text[] DEFAULT '{}'::text[] NOT NULL,
    CONSTRAINT products_attributes_check CHECK ((jsonb_typeof(attributes) = 'object'::text))
);


--
-- Name: reviews; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.reviews (
    id uuid DEFAULT gen_random_uuid() NOT NULL,
    product_id uuid NOT NULL,
    user_id bigint NOT NULL,
    order_id uuid NOT NULL,
    order_item_id uuid NOT NULL,
    rating smallint NOT NULL,
    content text,
    is_approved boolean DEFAULT false NOT NULL,
    admin_reply text,
    created_at timestamp(0) with time zone,
    updated_at timestamp(0) with time zone,
    image_paths text[] DEFAULT '{}'::text[] NOT NULL,
    CONSTRAINT reviews_rating_check CHECK (((rating >= 1) AND (rating <= 5)))
);


--
-- Name: product_review_stats; Type: VIEW; Schema: public; Owner: -
--

CREATE VIEW public.product_review_stats AS
 SELECT p.id AS product_id,
    (COALESCE(round(avg(r.rating), 2), (0)::numeric))::numeric(3,2) AS rating_avg,
    (count(r.id))::integer AS rating_count
   FROM (public.products p
     LEFT JOIN public.reviews r ON (((r.product_id = p.id) AND r.is_approved)))
  GROUP BY p.id;


--
-- Name: product_variants; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.product_variants (
    id uuid DEFAULT gen_random_uuid() NOT NULL,
    product_id uuid NOT NULL,
    sku character varying(80) NOT NULL,
    barcode character varying(50),
    name character varying(150) NOT NULL,
    option_values jsonb DEFAULT '{}'::jsonb NOT NULL,
    price numeric(12,0) NOT NULL,
    compare_price numeric(12,0),
    cost_price numeric(12,0),
    weight_gram integer,
    is_active boolean DEFAULT true NOT NULL,
    created_at timestamp(0) with time zone,
    updated_at timestamp(0) with time zone,
    CONSTRAINT variants_options_check CHECK ((jsonb_typeof(option_values) = 'object'::text)),
    CONSTRAINT variants_values_check CHECK (((price >= (0)::numeric) AND ((compare_price IS NULL) OR (compare_price >= price)) AND ((cost_price IS NULL) OR (cost_price >= (0)::numeric)) AND ((weight_gram IS NULL) OR (weight_gram >= 0))))
);


--
-- Name: shop_settings; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.shop_settings (
    key character varying(100) NOT NULL,
    value jsonb NOT NULL,
    created_at timestamp(0) with time zone,
    updated_at timestamp(0) with time zone
);


--
-- Name: user_oauth_accounts; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.user_oauth_accounts (
    id uuid DEFAULT gen_random_uuid() NOT NULL,
    user_id bigint NOT NULL,
    provider character varying(30) NOT NULL,
    provider_id character varying(150) NOT NULL,
    created_at timestamp(0) with time zone,
    updated_at timestamp(0) with time zone,
    CONSTRAINT oauth_provider_check CHECK ((((provider)::text = ANY ((ARRAY['google'::character varying, 'facebook'::character varying])::text[])) AND (btrim((provider_id)::text) <> ''::text)))
);


--
-- Name: users; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.users (
    id bigint NOT NULL,
    name character varying(255) NOT NULL,
    email public.citext NOT NULL,
    email_verified_at timestamp(0) without time zone,
    password character varying(255) NOT NULL,
    remember_token character varying(100),
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    role character varying(20) DEFAULT 'customer'::character varying NOT NULL,
    is_active boolean DEFAULT true NOT NULL,
    phone character varying(20),
    avatar_path character varying(1024),
    last_login_at timestamp(0) with time zone,
    gender character varying(10),
    birthday date,
    skin_type character varying(30),
    loyalty_points integer DEFAULT 0 NOT NULL,
    skin_concerns text[] DEFAULT '{}'::text[] NOT NULL,
    CONSTRAINT users_gender_check CHECK (((gender IS NULL) OR ((gender)::text = ANY ((ARRAY['female'::character varying, 'male'::character varying, 'other'::character varying])::text[])))),
    CONSTRAINT users_points_check CHECK ((loyalty_points >= 0)),
    CONSTRAINT users_role_check CHECK (((role)::text = ANY ((ARRAY['customer'::character varying, 'staff'::character varying, 'admin'::character varying])::text[])))
);


--
-- Name: users_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.users_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: users_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.users_id_seq OWNED BY public.users.id;


--
-- Name: wishlists; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.wishlists (
    user_id bigint NOT NULL,
    product_id uuid NOT NULL,
    created_at timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL
);


--
-- Name: audit_logs id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.audit_logs ALTER COLUMN id SET DEFAULT nextval('public.audit_logs_id_seq'::regclass);


--
-- Name: banners id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.banners ALTER COLUMN id SET DEFAULT nextval('public.banners_id_seq'::regclass);


--
-- Name: brands id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.brands ALTER COLUMN id SET DEFAULT nextval('public.brands_id_seq'::regclass);


--
-- Name: categories id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.categories ALTER COLUMN id SET DEFAULT nextval('public.categories_id_seq'::regclass);


--
-- Name: contact_messages id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.contact_messages ALTER COLUMN id SET DEFAULT nextval('public.contact_messages_id_seq'::regclass);


--
-- Name: coupon_usages id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.coupon_usages ALTER COLUMN id SET DEFAULT nextval('public.coupon_usages_id_seq'::regclass);


--
-- Name: coupons id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.coupons ALTER COLUMN id SET DEFAULT nextval('public.coupons_id_seq'::regclass);


--
-- Name: failed_jobs id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.failed_jobs ALTER COLUMN id SET DEFAULT nextval('public.failed_jobs_id_seq'::regclass);


--
-- Name: inventory_movements id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.inventory_movements ALTER COLUMN id SET DEFAULT nextval('public.inventory_movements_id_seq'::regclass);


--
-- Name: loyalty_transactions id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.loyalty_transactions ALTER COLUMN id SET DEFAULT nextval('public.loyalty_transactions_id_seq'::regclass);


--
-- Name: migrations id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.migrations ALTER COLUMN id SET DEFAULT nextval('public.migrations_id_seq'::regclass);


--
-- Name: order_status_history id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.order_status_history ALTER COLUMN id SET DEFAULT nextval('public.order_status_history_id_seq'::regclass);


--
-- Name: personal_access_tokens id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.personal_access_tokens ALTER COLUMN id SET DEFAULT nextval('public.personal_access_tokens_id_seq'::regclass);


--
-- Name: users id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.users ALTER COLUMN id SET DEFAULT nextval('public.users_id_seq'::regclass);


--
-- Name: addresses addresses_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.addresses
    ADD CONSTRAINT addresses_pkey PRIMARY KEY (id);


--
-- Name: audit_logs audit_logs_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.audit_logs
    ADD CONSTRAINT audit_logs_pkey PRIMARY KEY (id);


--
-- Name: banners banners_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.banners
    ADD CONSTRAINT banners_pkey PRIMARY KEY (id);


--
-- Name: inventory_batches batches_id_variant_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.inventory_batches
    ADD CONSTRAINT batches_id_variant_unique UNIQUE (id, variant_id);


--
-- Name: brands brands_name_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.brands
    ADD CONSTRAINT brands_name_unique UNIQUE (name);


--
-- Name: brands brands_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.brands
    ADD CONSTRAINT brands_pkey PRIMARY KEY (id);


--
-- Name: brands brands_slug_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.brands
    ADD CONSTRAINT brands_slug_unique UNIQUE (slug);


--
-- Name: cart_items cart_items_cart_id_variant_id_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.cart_items
    ADD CONSTRAINT cart_items_cart_id_variant_id_unique UNIQUE (cart_id, variant_id);


--
-- Name: cart_items cart_items_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.cart_items
    ADD CONSTRAINT cart_items_pkey PRIMARY KEY (id);


--
-- Name: carts carts_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.carts
    ADD CONSTRAINT carts_pkey PRIMARY KEY (id);


--
-- Name: categories categories_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.categories
    ADD CONSTRAINT categories_pkey PRIMARY KEY (id);


--
-- Name: categories categories_slug_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.categories
    ADD CONSTRAINT categories_slug_unique UNIQUE (slug);


--
-- Name: contact_messages contact_messages_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.contact_messages
    ADD CONSTRAINT contact_messages_pkey PRIMARY KEY (id);


--
-- Name: coupon_usages coupon_usages_order_id_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.coupon_usages
    ADD CONSTRAINT coupon_usages_order_id_unique UNIQUE (order_id);


--
-- Name: coupon_usages coupon_usages_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.coupon_usages
    ADD CONSTRAINT coupon_usages_pkey PRIMARY KEY (id);


--
-- Name: coupons coupons_code_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.coupons
    ADD CONSTRAINT coupons_code_unique UNIQUE (code);


--
-- Name: coupons coupons_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.coupons
    ADD CONSTRAINT coupons_pkey PRIMARY KEY (id);


--
-- Name: failed_jobs failed_jobs_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.failed_jobs
    ADD CONSTRAINT failed_jobs_pkey PRIMARY KEY (id);


--
-- Name: failed_jobs failed_jobs_uuid_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.failed_jobs
    ADD CONSTRAINT failed_jobs_uuid_unique UNIQUE (uuid);


--
-- Name: inventory_batches inventory_batches_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.inventory_batches
    ADD CONSTRAINT inventory_batches_pkey PRIMARY KEY (id);


--
-- Name: inventory_batches inventory_batches_variant_id_batch_code_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.inventory_batches
    ADD CONSTRAINT inventory_batches_variant_id_batch_code_unique UNIQUE (variant_id, batch_code);


--
-- Name: inventory_movements inventory_movements_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.inventory_movements
    ADD CONSTRAINT inventory_movements_pkey PRIMARY KEY (id);


--
-- Name: inventory_movements inventory_operation_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.inventory_movements
    ADD CONSTRAINT inventory_operation_unique UNIQUE (operation_key);


--
-- Name: loyalty_transactions loyalty_transactions_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.loyalty_transactions
    ADD CONSTRAINT loyalty_transactions_pkey PRIMARY KEY (id);


--
-- Name: migrations migrations_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.migrations
    ADD CONSTRAINT migrations_pkey PRIMARY KEY (id);


--
-- Name: order_items order_items_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.order_items
    ADD CONSTRAINT order_items_pkey PRIMARY KEY (id);


--
-- Name: order_items order_items_purchase_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.order_items
    ADD CONSTRAINT order_items_purchase_unique UNIQUE (id, order_id, product_id);


--
-- Name: order_status_history order_status_history_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.order_status_history
    ADD CONSTRAINT order_status_history_pkey PRIMARY KEY (id);


--
-- Name: orders orders_id_coupon_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.orders
    ADD CONSTRAINT orders_id_coupon_unique UNIQUE (id, coupon_id);


--
-- Name: orders orders_id_user_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.orders
    ADD CONSTRAINT orders_id_user_unique UNIQUE (id, user_id);


--
-- Name: orders orders_idempotency_key_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.orders
    ADD CONSTRAINT orders_idempotency_key_unique UNIQUE (idempotency_key);


--
-- Name: orders orders_order_code_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.orders
    ADD CONSTRAINT orders_order_code_unique UNIQUE (order_code);


--
-- Name: orders orders_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.orders
    ADD CONSTRAINT orders_pkey PRIMARY KEY (id);


--
-- Name: password_reset_tokens password_reset_tokens_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.password_reset_tokens
    ADD CONSTRAINT password_reset_tokens_pkey PRIMARY KEY (email);


--
-- Name: personal_access_tokens personal_access_tokens_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.personal_access_tokens
    ADD CONSTRAINT personal_access_tokens_pkey PRIMARY KEY (id);


--
-- Name: personal_access_tokens personal_access_tokens_token_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.personal_access_tokens
    ADD CONSTRAINT personal_access_tokens_token_unique UNIQUE (token);


--
-- Name: posts posts_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.posts
    ADD CONSTRAINT posts_pkey PRIMARY KEY (id);


--
-- Name: posts posts_slug_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.posts
    ADD CONSTRAINT posts_slug_unique UNIQUE (slug);


--
-- Name: product_images product_images_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.product_images
    ADD CONSTRAINT product_images_pkey PRIMARY KEY (id);


--
-- Name: product_variants product_variants_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.product_variants
    ADD CONSTRAINT product_variants_pkey PRIMARY KEY (id);


--
-- Name: product_variants product_variants_sku_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.product_variants
    ADD CONSTRAINT product_variants_sku_unique UNIQUE (sku);


--
-- Name: products products_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.products
    ADD CONSTRAINT products_pkey PRIMARY KEY (id);


--
-- Name: products products_slug_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.products
    ADD CONSTRAINT products_slug_unique UNIQUE (slug);


--
-- Name: reviews reviews_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.reviews
    ADD CONSTRAINT reviews_pkey PRIMARY KEY (id);


--
-- Name: reviews reviews_product_id_user_id_order_id_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.reviews
    ADD CONSTRAINT reviews_product_id_user_id_order_id_unique UNIQUE (product_id, user_id, order_id);


--
-- Name: shop_settings shop_settings_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.shop_settings
    ADD CONSTRAINT shop_settings_pkey PRIMARY KEY (key);


--
-- Name: user_oauth_accounts user_oauth_accounts_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.user_oauth_accounts
    ADD CONSTRAINT user_oauth_accounts_pkey PRIMARY KEY (id);


--
-- Name: user_oauth_accounts user_oauth_accounts_provider_provider_id_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.user_oauth_accounts
    ADD CONSTRAINT user_oauth_accounts_provider_provider_id_unique UNIQUE (provider, provider_id);


--
-- Name: user_oauth_accounts user_oauth_accounts_user_id_provider_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.user_oauth_accounts
    ADD CONSTRAINT user_oauth_accounts_user_id_provider_unique UNIQUE (user_id, provider);


--
-- Name: users users_email_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.users
    ADD CONSTRAINT users_email_unique UNIQUE (email);


--
-- Name: users users_phone_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.users
    ADD CONSTRAINT users_phone_unique UNIQUE (phone);


--
-- Name: users users_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.users
    ADD CONSTRAINT users_pkey PRIMARY KEY (id);


--
-- Name: product_variants variants_id_product_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.product_variants
    ADD CONSTRAINT variants_id_product_unique UNIQUE (id, product_id);


--
-- Name: wishlists wishlists_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.wishlists
    ADD CONSTRAINT wishlists_pkey PRIMARY KEY (user_id, product_id);


--
-- Name: addresses_one_default_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX addresses_one_default_idx ON public.addresses USING btree (user_id) WHERE is_default;


--
-- Name: addresses_user_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX addresses_user_id_index ON public.addresses USING btree (user_id);


--
-- Name: audit_logs_created_at_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX audit_logs_created_at_index ON public.audit_logs USING btree (created_at);


--
-- Name: audit_logs_entity_entity_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX audit_logs_entity_entity_id_index ON public.audit_logs USING btree (entity, entity_id);


--
-- Name: audit_logs_user_id_created_at_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX audit_logs_user_id_created_at_index ON public.audit_logs USING btree (user_id, created_at);


--
-- Name: banners_position_is_active_sort_order_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX banners_position_is_active_sort_order_index ON public.banners USING btree ("position", is_active, sort_order);


--
-- Name: cart_items_variant_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX cart_items_variant_id_index ON public.cart_items USING btree (variant_id);


--
-- Name: carts_one_guest_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX carts_one_guest_idx ON public.carts USING btree (session_id) WHERE (session_id IS NOT NULL);


--
-- Name: carts_one_user_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX carts_one_user_idx ON public.carts USING btree (user_id) WHERE (user_id IS NOT NULL);


--
-- Name: categories_parent_id_sort_order_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX categories_parent_id_sort_order_index ON public.categories USING btree (parent_id, sort_order);


--
-- Name: contact_messages_assigned_to_status_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX contact_messages_assigned_to_status_index ON public.contact_messages USING btree (assigned_to, status);


--
-- Name: contact_messages_phone_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX contact_messages_phone_index ON public.contact_messages USING btree (phone);


--
-- Name: contact_messages_product_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX contact_messages_product_id_index ON public.contact_messages USING btree (product_id);


--
-- Name: contact_messages_status_created_at_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX contact_messages_status_created_at_index ON public.contact_messages USING btree (status, created_at);


--
-- Name: contact_messages_user_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX contact_messages_user_id_index ON public.contact_messages USING btree (user_id);


--
-- Name: contact_messages_variant_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX contact_messages_variant_id_index ON public.contact_messages USING btree (variant_id);


--
-- Name: coupon_usages_coupon_id_user_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX coupon_usages_coupon_id_user_id_index ON public.coupon_usages USING btree (coupon_id, user_id);


--
-- Name: coupon_usages_user_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX coupon_usages_user_id_index ON public.coupon_usages USING btree (user_id);


--
-- Name: coupons_is_active_ends_at_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX coupons_is_active_ends_at_index ON public.coupons USING btree (is_active, ends_at);


--
-- Name: inventory_batches_variant_id_expiry_date_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX inventory_batches_variant_id_expiry_date_index ON public.inventory_batches USING btree (variant_id, expiry_date);


--
-- Name: inventory_movements_batch_id_created_at_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX inventory_movements_batch_id_created_at_index ON public.inventory_movements USING btree (batch_id, created_at);


--
-- Name: inventory_movements_created_by_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX inventory_movements_created_by_index ON public.inventory_movements USING btree (created_by);


--
-- Name: inventory_movements_order_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX inventory_movements_order_id_index ON public.inventory_movements USING btree (order_id);


--
-- Name: loyalty_transactions_order_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX loyalty_transactions_order_id_index ON public.loyalty_transactions USING btree (order_id);


--
-- Name: loyalty_transactions_user_id_created_at_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX loyalty_transactions_user_id_created_at_index ON public.loyalty_transactions USING btree (user_id, created_at);


--
-- Name: order_items_batch_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX order_items_batch_id_index ON public.order_items USING btree (batch_id);


--
-- Name: order_items_order_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX order_items_order_id_index ON public.order_items USING btree (order_id);


--
-- Name: order_items_product_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX order_items_product_id_index ON public.order_items USING btree (product_id);


--
-- Name: order_items_variant_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX order_items_variant_id_index ON public.order_items USING btree (variant_id);


--
-- Name: order_status_history_changed_by_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX order_status_history_changed_by_index ON public.order_status_history USING btree (changed_by);


--
-- Name: order_status_history_order_id_created_at_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX order_status_history_order_id_created_at_index ON public.order_status_history USING btree (order_id, created_at);


--
-- Name: orders_coupon_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX orders_coupon_id_index ON public.orders USING btree (coupon_id);


--
-- Name: orders_receiver_phone_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX orders_receiver_phone_index ON public.orders USING btree (receiver_phone);


--
-- Name: orders_status_created_at_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX orders_status_created_at_index ON public.orders USING btree (status, created_at);


--
-- Name: orders_user_id_created_at_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX orders_user_id_created_at_index ON public.orders USING btree (user_id, created_at);


--
-- Name: personal_access_tokens_expires_at_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX personal_access_tokens_expires_at_index ON public.personal_access_tokens USING btree (expires_at);


--
-- Name: personal_access_tokens_tokenable_type_tokenable_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX personal_access_tokens_tokenable_type_tokenable_id_index ON public.personal_access_tokens USING btree (tokenable_type, tokenable_id);


--
-- Name: posts_author_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX posts_author_id_index ON public.posts USING btree (author_id);


--
-- Name: posts_is_published_published_at_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX posts_is_published_published_at_index ON public.posts USING btree (is_published, published_at);


--
-- Name: product_images_product_id_sort_order_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX product_images_product_id_sort_order_index ON public.product_images USING btree (product_id, sort_order);


--
-- Name: product_images_variant_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX product_images_variant_id_index ON public.product_images USING btree (variant_id);


--
-- Name: product_variants_barcode_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX product_variants_barcode_index ON public.product_variants USING btree (barcode);


--
-- Name: product_variants_product_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX product_variants_product_id_index ON public.product_variants USING btree (product_id);


--
-- Name: products_attributes_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX products_attributes_idx ON public.products USING gin (attributes);


--
-- Name: products_brand_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX products_brand_id_index ON public.products USING btree (brand_id);


--
-- Name: products_category_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX products_category_id_index ON public.products USING btree (category_id);


--
-- Name: products_is_active_is_featured_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX products_is_active_is_featured_index ON public.products USING btree (is_active, is_featured);


--
-- Name: products_name_trgm_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX products_name_trgm_idx ON public.products USING gin (name public.gin_trgm_ops);


--
-- Name: products_skin_types_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX products_skin_types_idx ON public.products USING gin (skin_types);


--
-- Name: reviews_approved_product_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX reviews_approved_product_idx ON public.reviews USING btree (product_id) WHERE is_approved;


--
-- Name: reviews_order_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX reviews_order_id_index ON public.reviews USING btree (order_id);


--
-- Name: reviews_order_item_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX reviews_order_item_id_index ON public.reviews USING btree (order_item_id);


--
-- Name: reviews_user_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX reviews_user_id_index ON public.reviews USING btree (user_id);


--
-- Name: users_role_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX users_role_index ON public.users USING btree (role);


--
-- Name: wishlists_product_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX wishlists_product_id_index ON public.wishlists USING btree (product_id);


--
-- Name: reviews reviews_delivery_guard; Type: TRIGGER; Schema: public; Owner: -
--

CREATE TRIGGER reviews_delivery_guard BEFORE INSERT OR UPDATE ON public.reviews FOR EACH ROW EXECUTE FUNCTION public.validate_review_delivery();


--
-- Name: addresses addresses_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.addresses
    ADD CONSTRAINT addresses_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: audit_logs audit_logs_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.audit_logs
    ADD CONSTRAINT audit_logs_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: cart_items cart_items_cart_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.cart_items
    ADD CONSTRAINT cart_items_cart_id_foreign FOREIGN KEY (cart_id) REFERENCES public.carts(id) ON DELETE CASCADE;


--
-- Name: cart_items cart_items_variant_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.cart_items
    ADD CONSTRAINT cart_items_variant_id_foreign FOREIGN KEY (variant_id) REFERENCES public.product_variants(id) ON DELETE RESTRICT;


--
-- Name: carts carts_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.carts
    ADD CONSTRAINT carts_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: categories categories_parent_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.categories
    ADD CONSTRAINT categories_parent_id_foreign FOREIGN KEY (parent_id) REFERENCES public.categories(id) ON DELETE SET NULL;


--
-- Name: contact_messages contact_messages_assigned_to_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.contact_messages
    ADD CONSTRAINT contact_messages_assigned_to_foreign FOREIGN KEY (assigned_to) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: contact_messages contact_messages_product_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.contact_messages
    ADD CONSTRAINT contact_messages_product_id_foreign FOREIGN KEY (product_id) REFERENCES public.products(id) ON DELETE RESTRICT;


--
-- Name: contact_messages contact_messages_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.contact_messages
    ADD CONSTRAINT contact_messages_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: contact_messages contacts_variant_product_fk; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.contact_messages
    ADD CONSTRAINT contacts_variant_product_fk FOREIGN KEY (variant_id, product_id) REFERENCES public.product_variants(id, product_id) ON DELETE SET NULL (variant_id);


--
-- Name: coupon_usages coupon_usage_order_coupon_fk; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.coupon_usages
    ADD CONSTRAINT coupon_usage_order_coupon_fk FOREIGN KEY (order_id, coupon_id) REFERENCES public.orders(id, coupon_id) ON DELETE RESTRICT;


--
-- Name: coupon_usages coupon_usage_order_user_fk; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.coupon_usages
    ADD CONSTRAINT coupon_usage_order_user_fk FOREIGN KEY (order_id, user_id) REFERENCES public.orders(id, user_id) DEFERRABLE INITIALLY DEFERRED;


--
-- Name: coupon_usages coupon_usages_coupon_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.coupon_usages
    ADD CONSTRAINT coupon_usages_coupon_id_foreign FOREIGN KEY (coupon_id) REFERENCES public.coupons(id) ON DELETE RESTRICT;


--
-- Name: coupon_usages coupon_usages_order_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.coupon_usages
    ADD CONSTRAINT coupon_usages_order_id_foreign FOREIGN KEY (order_id) REFERENCES public.orders(id) ON DELETE RESTRICT;


--
-- Name: coupon_usages coupon_usages_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.coupon_usages
    ADD CONSTRAINT coupon_usages_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: product_images images_variant_product_fk; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.product_images
    ADD CONSTRAINT images_variant_product_fk FOREIGN KEY (variant_id, product_id) REFERENCES public.product_variants(id, product_id) ON DELETE SET NULL (variant_id);


--
-- Name: inventory_batches inventory_batches_variant_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.inventory_batches
    ADD CONSTRAINT inventory_batches_variant_id_foreign FOREIGN KEY (variant_id) REFERENCES public.product_variants(id) ON DELETE RESTRICT;


--
-- Name: inventory_movements inventory_movements_batch_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.inventory_movements
    ADD CONSTRAINT inventory_movements_batch_id_foreign FOREIGN KEY (batch_id) REFERENCES public.inventory_batches(id) ON DELETE RESTRICT;


--
-- Name: inventory_movements inventory_movements_created_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.inventory_movements
    ADD CONSTRAINT inventory_movements_created_by_foreign FOREIGN KEY (created_by) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: inventory_movements inventory_movements_order_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.inventory_movements
    ADD CONSTRAINT inventory_movements_order_id_foreign FOREIGN KEY (order_id) REFERENCES public.orders(id) ON DELETE RESTRICT;


--
-- Name: loyalty_transactions loyalty_order_user_fk; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.loyalty_transactions
    ADD CONSTRAINT loyalty_order_user_fk FOREIGN KEY (order_id, user_id) REFERENCES public.orders(id, user_id) ON DELETE RESTRICT;


--
-- Name: loyalty_transactions loyalty_transactions_order_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.loyalty_transactions
    ADD CONSTRAINT loyalty_transactions_order_id_foreign FOREIGN KEY (order_id) REFERENCES public.orders(id) ON DELETE RESTRICT;


--
-- Name: loyalty_transactions loyalty_transactions_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.loyalty_transactions
    ADD CONSTRAINT loyalty_transactions_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE RESTRICT;


--
-- Name: order_items order_items_batch_variant_fk; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.order_items
    ADD CONSTRAINT order_items_batch_variant_fk FOREIGN KEY (batch_id, variant_id) REFERENCES public.inventory_batches(id, variant_id) ON DELETE RESTRICT;


--
-- Name: order_items order_items_order_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.order_items
    ADD CONSTRAINT order_items_order_id_foreign FOREIGN KEY (order_id) REFERENCES public.orders(id) ON DELETE CASCADE;


--
-- Name: order_items order_items_product_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.order_items
    ADD CONSTRAINT order_items_product_id_foreign FOREIGN KEY (product_id) REFERENCES public.products(id) ON DELETE RESTRICT;


--
-- Name: order_items order_items_variant_product_fk; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.order_items
    ADD CONSTRAINT order_items_variant_product_fk FOREIGN KEY (variant_id, product_id) REFERENCES public.product_variants(id, product_id) ON DELETE RESTRICT;


--
-- Name: order_status_history order_status_history_changed_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.order_status_history
    ADD CONSTRAINT order_status_history_changed_by_foreign FOREIGN KEY (changed_by) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: order_status_history order_status_history_order_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.order_status_history
    ADD CONSTRAINT order_status_history_order_id_foreign FOREIGN KEY (order_id) REFERENCES public.orders(id) ON DELETE CASCADE;


--
-- Name: orders orders_coupon_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.orders
    ADD CONSTRAINT orders_coupon_id_foreign FOREIGN KEY (coupon_id) REFERENCES public.coupons(id) ON DELETE RESTRICT;


--
-- Name: orders orders_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.orders
    ADD CONSTRAINT orders_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: posts posts_author_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.posts
    ADD CONSTRAINT posts_author_id_foreign FOREIGN KEY (author_id) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: product_images product_images_product_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.product_images
    ADD CONSTRAINT product_images_product_id_foreign FOREIGN KEY (product_id) REFERENCES public.products(id) ON DELETE CASCADE;


--
-- Name: product_variants product_variants_product_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.product_variants
    ADD CONSTRAINT product_variants_product_id_foreign FOREIGN KEY (product_id) REFERENCES public.products(id) ON DELETE CASCADE;


--
-- Name: products products_brand_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.products
    ADD CONSTRAINT products_brand_id_foreign FOREIGN KEY (brand_id) REFERENCES public.brands(id) ON DELETE RESTRICT;


--
-- Name: products products_category_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.products
    ADD CONSTRAINT products_category_id_foreign FOREIGN KEY (category_id) REFERENCES public.categories(id) ON DELETE RESTRICT;


--
-- Name: reviews reviews_order_user_fk; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.reviews
    ADD CONSTRAINT reviews_order_user_fk FOREIGN KEY (order_id, user_id) REFERENCES public.orders(id, user_id) ON DELETE RESTRICT;


--
-- Name: reviews reviews_product_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.reviews
    ADD CONSTRAINT reviews_product_id_foreign FOREIGN KEY (product_id) REFERENCES public.products(id) ON DELETE RESTRICT;


--
-- Name: reviews reviews_purchase_product_fk; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.reviews
    ADD CONSTRAINT reviews_purchase_product_fk FOREIGN KEY (order_item_id, order_id, product_id) REFERENCES public.order_items(id, order_id, product_id) ON DELETE RESTRICT;


--
-- Name: reviews reviews_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.reviews
    ADD CONSTRAINT reviews_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE RESTRICT;


--
-- Name: user_oauth_accounts user_oauth_accounts_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.user_oauth_accounts
    ADD CONSTRAINT user_oauth_accounts_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: wishlists wishlists_product_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.wishlists
    ADD CONSTRAINT wishlists_product_id_foreign FOREIGN KEY (product_id) REFERENCES public.products(id) ON DELETE CASCADE;


--
-- Name: wishlists wishlists_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.wishlists
    ADD CONSTRAINT wishlists_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- PostgreSQL database dump complete
--

\unrestrict o1xqQ4cXeNFbSpXj5f8Mu8ybSmDpGymdoxYZZFRQQsFnraxzd1ckSUgKC6RiPmD

