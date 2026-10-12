<?php
namespace App\Jobs;
class DeleteReportExport implements \Illuminate\Contracts\Queue\ShouldQueue
{
    use \Illuminate\Foundation\Queue\Queueable;
    public function __construct(public string $id) {}
    public function handle(): void { app(\App\Services\ReportExportService::class)->disk()->delete('exports/'.$this->id.'.csv'); }
}
