<?php
namespace App\Filament\Resources\ContactMessageResource\Pages;

use App\Filament\Pages\ManageAdminRecords;
use App\Filament\Resources\ContactMessageResource;

class ManageContactMessage extends ManageAdminRecords
{
    public function getTabs(): array {
        return ['all' => \Filament\Schemas\Components\Tabs\Tab::make('Tất cả trong quyền'),
            'unassigned' => \Filament\Schemas\Components\Tabs\Tab::make('Chưa phân công')->modifyQueryUsing(fn ($query) => $query->whereNull('assigned_to')->where('status', 'new')),
            'mine' => \Filament\Schemas\Components\Tabs\Tab::make('Của tôi')->modifyQueryUsing(fn ($query) => $query->where('assigned_to', auth()->id())),
            'pending' => \Filament\Schemas\Components\Tabs\Tab::make('Chưa xử lý')->modifyQueryUsing(fn ($query) => $query->whereIn('status', ['new','in_progress'])),
            'done' => \Filament\Schemas\Components\Tabs\Tab::make('Đã xong')->modifyQueryUsing(fn ($query) => $query->whereIn('status', ['resolved','closed']))];
    }
    protected static string $resource = ContactMessageResource::class;

}

