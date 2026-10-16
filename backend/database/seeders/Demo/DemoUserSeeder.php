<?php
namespace Database\Seeders\Demo;
use App\Models\{Address,User};
use Illuminate\Support\Arr;
class DemoUserSeeder extends DemoSeeder
{
    public function run(): void
    {
        $c=$this->context();
        foreach(DemoContext::data('users') as $row) {
            if(!str_starts_with($row['email'],'demo.') || !str_ends_with($row['email'],'@example.test') || !in_array($row['role'],['staff','customer'],true))throw new \RuntimeException('Demo account must use a reserved example.test email and staff/customer role.');
            $c->once($row['key'],User::class,fn()=>$c->insert(User::class,Arr::except($row,'key')+['password'=>config('demo.password'),'email_verified_at'=>$c->anchor]),['email'=>$row['email']]);
        }
        foreach(DemoContext::data('addresses') as $row){
            $id=DemoContext::uuid($row['key']);$user=$c->ref($row['user']);
            $c->once($row['key'],Address::class,fn()=>$c->insert(Address::class,Arr::except($row,['key','user'])+['id'=>$id,'user_id'=>$user->id]),['id'=>$id]);
        }
    }
}
