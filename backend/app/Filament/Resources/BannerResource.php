<?php
namespace App\Filament\Resources;

use App\Filament\Support\Fields;
use App\Models\Banner;
use App\Models\Category;
use Filament\Forms\Components as F;
use Filament\Schemas\Schema;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Tables\Columns as T;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class BannerResource extends AdminResource
{
    protected static ?string $model = Banner::class;
    protected static \BackedEnum|string|null $navigationIcon = 'heroicon-o-photo';
    protected static \UnitEnum|string|null $navigationGroup = 'Nội dung';
    protected static ?string $modelLabel = 'Banner';
    protected static ?string $pluralModelLabel = 'Banner';
    protected static ?int $navigationSort = 1;

    public static function form(Schema $form): Schema
    {
        return $form->components([
            F\TextInput::make('title')->label('Tên banner')->maxLength(200)->helperText('Tên để quản lý; không chèn chữ này lên ảnh.'),
            F\Select::make('position')->label('Nơi hiển thị')->options(Banner::POSITIONS)
                ->default(fn($livewire)=>filled($livewire->tableFilters['category_id']['value'] ?? null) ? 'category' : ($livewire->tableFilters['position']['value'] ?? 'home_hero'))->required()->live()
                ->afterStateUpdated(fn(Set $set)=>$set('category_id',null)),
            F\Select::make('category_id')->label('Danh mục áp dụng')->relationship('category','name',modifyQueryUsing:fn(Builder $query)=>$query->with('parent')->orderBy('sort_order')->orderBy('id'))
                ->getOptionLabelFromRecordUsing(fn(Category $record)=>$record->pathLabel().($record->is_active ? '' : ' (đã tắt)'))
                ->default(fn($livewire)=>$livewire->tableFilters['category_id']['value'] ?? null)
                ->searchable()->preload()->live()->visible(fn(Get $get)=>$get('position')==='category')->required()
                ->helperText('Chỉ hiển thị tại đúng danh mục này khi danh mục đang bật. Danh mục con dùng banner riêng.'),
            Fields::image('image_path', 'Ảnh desktop', 'banners')->required()
                ->helperText(function(Get $get){
                    $size=$get('position')==='home_hero' ? '1600 × 1200px' : (($get('position')==='category' && Category::whereKey($get('category_id'))->whereNotNull('parent_id')->exists()) ? '1800 × 280px' : '1800 × 360px');
                    return "Kích thước đề xuất: {$size}. Tối đa 5 MB, 16 triệu pixel. Giữ chủ thể ở giữa; ảnh có thể bị cắt mép. Không bắt buộc đúng kích thước đề xuất.";
                }),
            Fields::image('mobile_image_path', 'Ảnh mobile (tùy chọn)', 'banners')
                ->helperText(fn(Get $get)=>'Kích thước đề xuất: '.($get('position')==='home_hero' ? '1080 × 800px' : '900 × 360px').'. Để trống sẽ dùng ảnh desktop. GIF được chuyển thành ảnh tĩnh.'),
            F\TextInput::make('image_alt')->label('Mô tả ảnh')->maxLength(255)->placeholder('Ví dụ: Bộ sưu tập son môi sắc hồng')->helperText('Để trống sẽ dùng tên banner.'),
            F\Select::make('link_kind')->label('Khi khách nhấn vào banner')->options(['custom'=>'Nhập đường dẫn','none'=>'Chỉ xem ảnh, không mở trang','product'=>'Mở một sản phẩm','category'=>'Mở một danh mục'])
                ->default('custom')->afterStateHydrated(function($state,Set $set){if(blank($state))$set('link_kind','custom');})
                ->required()->live()->dehydrated(false)->afterStateUpdated(fn(Set $set)=>$set('link_target',null)),
            F\Select::make('link_target')->label('Chọn trang đích')->searchable()->live()->dehydrated(false)
                ->visible(fn(Get $get)=>in_array($get('link_kind'),['product','category']))
                ->required(fn(Get $get)=>in_array($get('link_kind'),['product','category']))
                ->getSearchResultsUsing(fn(string $search,Get $get)=>$get('link_kind')==='product'
                    ? app(\App\Services\PublicCatalog::class)->available()->where('name','ilike','%'.$search.'%')->limit(30)->pluck('name','id')->all()
                    : Category::visibleOnStorefront()->with('parent')->where('name','ilike','%'.$search.'%')->limit(30)->get()->mapWithKeys(fn($c)=>[$c->id=>$c->pathLabel()])->all())
                ->getOptionLabelUsing(fn($value,Get $get)=>$get('link_kind')==='product' && \Illuminate\Support\Str::isUuid((string)$value)
                    ? \App\Models\Product::find($value)?->name : (ctype_digit((string)$value) && strlen((string)$value)<=18 ? Category::find($value)?->pathLabel():null)),
            F\TextInput::make('link_url')->label('Đường dẫn đích (tùy chọn)')->maxLength(2000)->placeholder('/products hoặc https://…')
                ->visible(fn(Get $get)=>!$get('link_kind') || $get('link_kind')==='custom')->dehydratedWhenHidden()
                ->dehydrateStateUsing(fn($state,Get $get,$livewire)=>\App\Filament\Support\ActionValidation::run($livewire,fn()=>\App\Filament\Support\BannerDestination::resolve($get('link_kind')??'custom',$get('link_target'),$state)))
                ->rules([fn()=>function(string $attribute,$value,\Closure $fail){if(!Banner::validLink($value))$fail('Nhập đường dẫn nội bộ bắt đầu bằng / hoặc URL http/https hợp lệ.');}])
                ->helperText('Có link thì ảnh có thể nhấn. Để trống nếu chỉ hiển thị ảnh.'),
            F\Toggle::make('is_active')->label('Hiển thị trên website')->default(true)
                ->helperText('Hiển thị đến khi bạn chủ động tắt. Bật banner này sẽ tự tắt banner cũ tại cùng vị trí/danh mục trong một lần lưu.'),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table->stackedOnMobile()->recordAction(null)->recordUrl(null)->columns([
            T\TextColumn::make('title')->label('Tiêu đề')->searchable()->wrap(),
            T\ImageColumn::make('image_path')->label('Ảnh')->getStateUsing(fn(Banner $record)=>route('admin.media',['path'=>$record->image_path]))
                ->imageHeight(64)->imageWidth(128)
                ->extraImgAttributes(fn (Banner $record) => ['alt' => $record->image_alt ?: ($record->title ?: 'Ảnh banner'), 'style' => 'object-fit:contain']),
            T\TextColumn::make('position')->label('Nơi hiển thị')->formatStateUsing(fn(string $state)=>Banner::POSITIONS[$state] ?? $state)->searchable()->wrap(),
            T\TextColumn::make('category.name')->label('Danh mục')->getStateUsing(fn(Banner $record)=>$record->category?->pathLabel())->placeholder('—')->wrap(),
            T\TextColumn::make('is_active')->label('Trạng thái')->formatStateUsing(fn(bool $state)=>$state ? 'Đang hiển thị' : 'Đã tắt')->badge()->color(fn(bool $state)=>$state ? 'success' : 'gray'),
        ])->modifyQueryUsing(fn(Builder $query)=>$query->with('category.parent'))
            ->filters([
                \Filament\Tables\Filters\SelectFilter::make('position')->label('Nơi hiển thị')->options(Banner::POSITIONS),
                \Filament\Tables\Filters\SelectFilter::make('category_id')->label('Danh mục')->options(fn()=>Category::with('parent')->orderBy('sort_order')->get()->mapWithKeys(fn(Category $c)=>[$c->id=>$c->pathLabel()])->all())->searchable(),
                \Filament\Tables\Filters\TernaryFilter::make('is_active')->label('Hiển thị trên website'),
            ])
            ->recordActions([
                \Filament\Actions\ViewAction::make()->label('Xem banner')->button()->extraAttributes(['style' => 'min-height:44px']),
                \Filament\Actions\EditAction::make()->label('Sửa')->button()->extraAttributes(['style' => 'min-height:44px'])->databaseTransaction(),
            ])->toolbarActions([])
            ->defaultSort('created_at', 'desc');
    }

    public static function getPages(): array
    {
        return ['index' => BannerResource\Pages\ManageBanner::route('/')];
    }

}

