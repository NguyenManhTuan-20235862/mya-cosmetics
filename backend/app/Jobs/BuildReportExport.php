<?php
namespace App\Jobs;
class BuildReportExport implements \Illuminate\Contracts\Queue\ShouldQueue
{
    use \Illuminate\Foundation\Queue\Queueable;
    public int $tries=1;
    public int $timeout=50;
    public function __construct(public string $id) {}
    public function handle(\App\Services\ReportExportService $service): void { $service->build($this->id); }
    public function failed(?\Throwable $error): void {
        $meta=\Illuminate\Support\Facades\Cache::get('report-export:'.$this->id);
        if ($meta && $meta['state']!=='ready') { $meta['state']='failed';\Illuminate\Support\Facades\Cache::put('report-export:'.$this->id,$meta,3600); }
        \App\Jobs\DeleteReportExport::dispatch($this->id)->delay(now()->addHour());
    }
}
