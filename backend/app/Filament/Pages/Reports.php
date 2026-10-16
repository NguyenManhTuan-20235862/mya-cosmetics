<?php
namespace App\Filament\Pages;
class Reports extends \Filament\Pages\Page
{
    protected static \BackedEnum|string|null $navigationIcon='heroicon-o-arrow-down-tray';
    protected static \UnitEnum|string|null $navigationGroup='Bán hàng';
    protected static ?string $title='Báo cáo và xuất CSV'; protected static ?string $slug='reports';
    protected string $view='filament.reports.exports';
    public array $data=[];
    #[\Livewire\Attributes\Locked] public array $exports=[];
    public static function canAccess(): bool { return auth()->user()?->isBackoffice() ?? false; }
    public function mount(): void {
        $this->data=['from'=>now('Asia/Ho_Chi_Minh')->startOfMonth()->toDateString(),'to'=>now('Asia/Ho_Chi_Minh')->toDateString(),'type'=>auth()->user()->isAdmin()?'delivered':'inventory','status'=>'','sku'=>'','reason'=>'','password'=>''];
        $this->exports=session('report-exports.'.auth()->id(),[]);
    }
    public function types(): array { return auth()->user()?->isAdmin() ? \App\Services\ReportExportService::TYPES : ['inventory'=>'Lịch sử kho vận hành']; }
    public function dateRange(string $range): void {
        $today=now('Asia/Ho_Chi_Minh');$this->data['to']=$today->toDateString();
        $this->data['from']=match($range){'today'=>$today->toDateString(),'week'=>$today->copy()->subDays(6)->toDateString(),'month'=>$today->copy()->startOfMonth()->toDateString(),default=>throw \Illuminate\Validation\ValidationException::withMessages(['data.from'=>'Khoảng ngày không hợp lệ.'])};
    }
    public function createExport(): void {
        try {
            $id=app(\App\Services\ReportExportService::class)->request(auth()->user(),$this->data['type']??'', $this->data,$this->data['reason']??null,$this->data['password']??null);
            $this->exports=array_slice(array_merge([$id],$this->exports),0,20);
            session(['report-exports.'.auth()->id()=>$this->exports]);
            \Filament\Notifications\Notification::make()->title('Đã gửi yêu cầu xuất CSV')->success()->send();
        } catch (\Illuminate\Validation\ValidationException $error) {
            foreach ($error->errors() as $field=>$messages) { $this->addError('data.'.$field,$messages[0]); }
        } finally { $this->data['password']=''; }
    }
    public function files(): array {
        $files=[];
        foreach ($this->exports as $id) {
            try { $files[$id]=app(\App\Services\ReportExportService::class)->metadata(auth()->user(),$id); }
            catch (\Symfony\Component\HttpKernel\Exception\HttpException $error) { if (!in_array($error->getStatusCode(),[403,404],true)) { throw $error; } }
        }
        return $files;
    }
}
