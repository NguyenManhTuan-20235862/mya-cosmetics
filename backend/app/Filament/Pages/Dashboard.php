<?php
namespace App\Filament\Pages;
class Dashboard extends \Filament\Pages\Dashboard
{
    protected static ?string $title='Tổng quan';
    protected static ?string $navigationLabel='Tổng quan';
    public function dateRange(string $range): void {
        $today=now('Asia/Ho_Chi_Minh');
        $this->to=$today->toDateString();
        $this->from=match($range){'today'=>$today->toDateString(),'week'=>$today->copy()->subDays(6)->toDateString(),'month'=>$today->copy()->startOfMonth()->toDateString(),default=>throw \Illuminate\Validation\ValidationException::withMessages(['from'=>'Khoảng ngày không hợp lệ.'])};
        $this->apply();
    }
    protected string $view='filament.reports.dashboard';
    public string $from=''; public string $to='';
    #[\Livewire\Attributes\Locked] public array $applied=[];
    public function mount(): void {
        $this->from=now('Asia/Ho_Chi_Minh')->startOfMonth()->toDateString();$this->to=now('Asia/Ho_Chi_Minh')->toDateString();
        $this->applied=['from'=>$this->from,'to'=>$this->to];
    }
    public function report(): array { return app(\App\Services\ReportService::class)->dashboard(auth()->user(),$this->applied); }
    public function apply(): void {
        try {
            app(\App\Services\ReportService::class)->filters(['from'=>$this->from,'to'=>$this->to]);
            $this->resetErrorBag();$this->applied=['from'=>$this->from,'to'=>$this->to];
        } catch (\Illuminate\Validation\ValidationException $error) {
            foreach ($error->errors() as $field=>$messages) { $this->addError($field,$messages[0]); }
        }
    }
}
