# 158.5 — Origin operational write fence

When `config('store-integration.enabled')` is true, Store is authoritative for commercial product fields (name, identifiers, product/variant attributes, categories/brands, common price, active), inventory, and operational orders. Existing Origin records are retained as legacy history. Default false; no production flag was changed.

## Enforcement

- Server services deny 409 STORE_OWNED_WRITE_BLOCKED before legacy inventory receipt/move/metadata/orderMovement, quote/create/adjust/settle/contact/note/status/FEFO/history, product creation and CSV preview/confirm. Store checkout and sync projection only use dedicated tables, not legacy writes.
- Eloquent model and builder guards also deny quiet saves, mass update/delete/insert/upsert/increment, so hiding actions or using legacy repositories cannot bypass. Product/variant/brand/category creation/deletion denied; allowlisted website content only (Product slug, description, skin/usage/highlight information, feature flag; Variant compare_price; Brand logo/description/slug; Category image/alt/slug/presentation sort). No updates to prices, cost, barcode, SKU, active, parent, catalog name or relation.
- Filament policies and actions are read-only for legacy order/inventory and owned-field form edits. Legacy order/history/print remain available to authorized operators. Dashboard and stock alert displays explicitly direct current operational work to Store; local exports labeled historical. Website content/SEO/gallery continue to work.
- Known standalone tools using raw DB writes reject under the flag. This is an application fence, not a general SQL firewall; untrusted direct SQL, migrations and manually invoking lower-level query builders can bypass it. Stage160/162 must verify separate runtime/migration credentials and database grants stripping DML on legacy inventory/order/owned catalog tables or appropriate column-restricted privileges, disabling legacy jobs/tools/import paths and checking no dual writer. No DB storage/history deletion and no production toggle.
- Mapped web review currently deferred because legacy review FK requires local order; do not fabricate a legacy financial order to enable a review.

## Verification

PHP syntax lint passed on 40 changed/new PHP files using existing local PHP image (read-only mount, no network). `backend/tools/store-owned-guards-smoke.php` is a disposable local *_test fixture for flag-off original services, flag-on 409 model/bulk/service, permitted website changes, invariance of historical rows and Filament rights. Runtime execution coordinated with 158.6 fixture runner; currently pending. No production/data changes.
