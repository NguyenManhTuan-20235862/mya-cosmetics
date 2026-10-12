<?php
namespace App\Filament\Resources\CouponResource\Pages;
class ManageCoupons extends \App\Filament\Pages\ManageAdminRecords {
    protected static string $resource = \App\Filament\Resources\CouponResource::class;
    protected function getHeaderActions(): array { return [\Filament\Actions\CreateAction::make()->label('Tạo coupon')
        ->using(fn (array $data, $livewire) => \App\Filament\Support\ActionValidation::run($livewire,
            fn () => app(\App\Services\CouponService::class)->save(auth()->user(), $data)))]; }
}
