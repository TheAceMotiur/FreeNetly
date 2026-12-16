<?php

namespace Tests\Feature;

use App\Models\ManagedDatabase;
use App\Models\User;
use App\Services\PanelHelper;
use App\Services\StorageUsage;
use App\Services\SystemInfo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

class StorageUsageTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_mailbox_size_comes_from_the_helper(): void
    {
        $helper = Mockery::mock(PanelHelper::class);
        $helper->shouldReceive('run')->once()->with('mail:size', 'example.com', 'info')->andReturn('5242880');
        $this->app->instance(PanelHelper::class, $helper);

        $this->assertSame(5242880, app(StorageUsage::class)->mailboxBytes('Info@Example.com'));
    }

    public function test_a_missing_mailbox_counts_as_zero(): void
    {
        $usage = Mockery::mock(StorageUsage::class)->makePartial();
        $this->app->instance(StorageUsage::class, $usage);
        $usage->shouldReceive('mailboxBytes')->andReturn(0);

        $this->assertSame(0, app(StorageUsage::class)->mailboxBytes('nobody@example.com'));
    }

    public function test_a_broken_helper_gives_zero_and_not_an_error(): void
    {
        $helper = Mockery::mock(PanelHelper::class);
        $helper->shouldReceive('run')->andThrow(new \RuntimeException('Permission denied'));
        $this->app->instance(PanelHelper::class, $helper);

        $this->assertSame(0, app(StorageUsage::class)->databaseBytes('shop'));
    }

    public function test_several_database_sizes_come_from_one_helper_call(): void
    {
        $helper = Mockery::mock(PanelHelper::class);
        $helper->shouldReceive('run')->once()->with('db:sizes', 'shop', 'blog')
            ->andReturn('{"shop": 1024, "blog": 2048}');
        $this->app->instance(PanelHelper::class, $helper);

        $this->assertSame(
            ['shop' => 1024, 'blog' => 2048],
            app(StorageUsage::class)->databaseSizes(['shop', 'blog']),
        );
    }

    public function test_the_database_page_shows_the_size(): void
    {
        $user = User::factory()->create(['role' => 'operator']);
        ManagedDatabase::create(['name' => 'shop', 'username' => 'shop_u', 'user_id' => $user->id]);

        $usage = Mockery::mock(StorageUsage::class);
        $usage->shouldReceive('databaseSizes')->once()->with(['shop'])->andReturn(['shop' => 1048576]);
        $this->app->instance(StorageUsage::class, $usage);

        $this->actingAs($user)
            ->get('/databases')
            ->assertOk()
            ->assertSee(SystemInfo::formatBytes(1048576))
            ->assertSee('All databases');
    }
}
