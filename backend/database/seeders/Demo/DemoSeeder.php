<?php
namespace Database\Seeders\Demo;
abstract class DemoSeeder extends \Illuminate\Database\Seeder
{
    protected function context(): DemoContext
    {
        DemoContext::guard();
        if (!app()->bound(DemoContext::class)) throw new \RuntimeException('Run DemoDatabaseSeeder, not a child seeder directly.');
        return app(DemoContext::class);
    }
}
