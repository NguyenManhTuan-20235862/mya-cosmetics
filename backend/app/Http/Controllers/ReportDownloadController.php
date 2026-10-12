<?php
namespace App\Http\Controllers;
class ReportDownloadController
{
    public function __invoke(\Illuminate\Http\Request $request, string $export)
    {
        $service=app(\App\Services\ReportExportService::class);
        $meta=$service->metadata($request->user(),$export);
        abort_unless($meta['state']==='ready',404);
        $stream=$service->disk()->readStream($meta['path']);
        abort_unless(is_resource($stream),404);
        app(\App\Services\AuditService::class)->record($request->user(),'report.downloaded',$request->user(),['scope'=>$export,'fields'=>['type'=>$meta['type']]]);
        return response()->streamDownload(function() use($stream) { try { fpassthru($stream); } finally { fclose($stream); } },
            'mya-'.$meta['type'].'-'.$meta['filters']['from'].'-'.$meta['filters']['to'].'.csv',
            ['Content-Type'=>'text/csv; charset=UTF-8','Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff']);
    }
}
