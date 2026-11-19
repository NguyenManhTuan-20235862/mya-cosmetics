<x-filament-panels::page class="product-create-page">
    <style>
        .product-create-page .fi-section { border-radius: 14px; }
        .product-create-page .fi-section-header { padding-block: 18px; }
        .product-create-page .fi-fo-table-repeater { overflow-x: auto; }
        .product-create-page .fi-fo-table-repeater table { min-width: 720px; }
        .product-create-page .product-create-variant-identity { row-gap: 8px; }
        .product-create-page .fi-sc-actions.fi-sticky .fi-ac { width: auto; max-width: calc(100vw - 32px); inset-inline-end: 24px; margin-inline: 0; z-index: 20; }
        .product-create-page { padding-bottom: 96px; }
        .product-create-page .filepond--item { width: calc(33.333% - 8px); }
        @media (min-width: 1024px) {
            .product-create-sidebar { position: sticky; top: 88px; align-self: start; }
        }
    </style>
    {{ $this->content }}
</x-filament-panels::page>
