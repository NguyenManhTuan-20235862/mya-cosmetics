<?php
namespace App\Filament\Pages;
use App\Services\ProductCsvService;
use Livewire\Attributes\Locked;
class ImportProducts extends \Filament\Pages\Page
{
    use \Livewire\WithFileUploads;
    protected static \BackedEnum|string|null $navigationIcon = 'heroicon-o-arrow-up-tray';
    protected static \UnitEnum|string|null $navigationGroup = 'Danh mục';
    protected static ?string $title = 'Nhập sản phẩm CSV'; protected static ?string $slug = 'import-products';
    protected string $view = 'filament.catalog.import'; public $csv;
    #[Locked] public ?string $draftToken = null;
    public static function canAccess(): bool { return !\App\Services\StoreOwnedWrites::enabled() && (auth()->user()?->isAdmin() ?? false); }
    public function preview(): void {
        abort_unless(self::canAccess(), 403);
        $this->validate(['csv' => 'required|file|mimes:csv,txt|max:2048'], [
            'csv.required' => 'Vui lòng chọn file CSV sản phẩm trước khi xem trước.',
            'csv.file' => 'File tải lên không hợp lệ. Vui lòng chọn lại file CSV.',
            'csv.mimes' => 'Vui lòng chọn file CSV hoặc TXT mã hóa UTF-8.',
            'csv.max' => 'File CSV không được vượt quá 2 MB.',
        ]);
        try { $this->draftToken = app(ProductCsvService::class)->preview(auth()->user(), $this->csv->getRealPath()); }
        finally { if ($this->csv instanceof \Livewire\Features\SupportFileUploads\TemporaryUploadedFile) { $this->csv->delete(); } $this->csv = null; }
    }
    public function confirm(): void {
        abort_unless(self::canAccess() && $this->draftToken, 403);
        try { app(ProductCsvService::class)->confirm(auth()->user(), $this->draftToken); }
        catch (\Illuminate\Contracts\Cache\LockTimeoutException) {
            \Filament\Notifications\Notification::make()->title('Phiên nhập đang được xử lý. Hãy thử lại sau.')->warning()->send(); return;
        }
        \Filament\Notifications\Notification::make()->title('Đã xử lý CSV — xem kết quả từng nhóm')->success()->send();
    }
    public function results(): array {
        abort_unless(self::canAccess(), 403); return $this->draftToken ? app(ProductCsvService::class)->summary(auth()->user(), $this->draftToken) : [];
    }
    public function template() {
        abort_unless(self::canAccess(), 403);
        return response()->streamDownload(function () {
            $stream = fopen('php://output', 'w'); fwrite($stream, "\xEF\xBB\xBF");
            fputcsv($stream, ProductCsvService::HEADERS, ',', '"', '');
            fputcsv($stream, ['serum-mau', 'Serum mẫu', '', '', 'SERUM-30', '30ml', '150000', '', '', '', ''], ',', '"', '');
            fclose($stream);
        }, 'products-template.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }
    public function downloadErrors() {
        abort_unless(self::canAccess() && $this->draftToken, 403);
        $body = app(ProductCsvService::class)->errorsCsv(auth()->user(), $this->draftToken);
        return response()->streamDownload(fn () => print($body), 'products-errors.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }
}
