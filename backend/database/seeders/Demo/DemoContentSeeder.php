<?php
namespace Database\Seeders\Demo;
use App\Models\{Banner,Post};
class DemoContentSeeder extends DemoSeeder
{
    public function run(): void
    {
        $c=$this->context();
        foreach(DemoContext::data('banners') as $r)$c->once($r['key'],Banner::class,fn()=>Banner::create(['title'=>$r['title'],'image_path'=>$c->asset('banners',$r['image']),'link_url'=>$r['link_url'],'position'=>$r['position'],'is_active'=>$r['is_active']]),['title'=>$r['title']]);
        foreach(DemoContext::data('posts') as $r)$c->once($r['key'],Post::class,fn()=>Post::create(['title'=>$r['title'],'slug'=>$r['slug'],'excerpt'=>$r['excerpt'],'content'=>$r['content'],'thumbnail_path'=>$c->asset('posts',$r['image']),'is_published'=>$r['is_published'],'published_at'=>$r['is_published'] ? $c->anchor->addDays($r['publish_days']):null,'author_id'=>$r['author'] ? $c->ref($r['author'])->id:$c->admin->id]),['slug'=>$r['slug']]);
    }
}
