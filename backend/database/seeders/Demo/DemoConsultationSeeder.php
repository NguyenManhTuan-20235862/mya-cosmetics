<?php
namespace Database\Seeders\Demo;
use App\Models\ContactMessage;
use App\Services\ConsultationService;
class DemoConsultationSeeder extends DemoSeeder
{
    public function run(): void
    {
        $c=$this->context();
        foreach(DemoContext::data('consultations') as $r)$c->once($r['key'],ContactMessage::class,fn()=>$c->at($c->anchor->subDays($r['days_ago']),function()use($c,$r){
            $row=ContactMessage::create(['name'=>$r['name'],'phone'=>$r['phone'],'email'=>$r['email'],'message'=>$r['message'],'source'=>'website',
                'user_id'=>$r['user'] ? $c->ref($r['user'])->id:null,'product_id'=>$r['product'] ? $c->ref($r['product'])->id:null,'status'=>'new']);
            if($r['assignee']){
                $staff=$c->ref($r['assignee']);app(ConsultationService::class)->claim($staff,$row->id);$row->refresh();
                if($r['status']!=='in_progress' || $r['internal_note'])$row=app(ConsultationService::class)->update($staff,$row->id,['expected_status'=>$row->status,'expected_assignee'=>$row->assigned_to,'status'=>$r['status'],'internal_note'=>$r['internal_note']]);
            }
            return $row;
        }),['email'=>$r['email']]);
    }
}
