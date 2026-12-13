<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Website;
use App\Services\SiteFiles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Mockery;
use Tests\TestCase;

class FileManagerTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_user_cannot_open_the_files_of_another_site(): void
    {
        $owner = User::factory()->create(['role' => 'operator']);
        $other = User::factory()->create(['role' => 'operator']);
        $site = $this->site($owner, 'example.com');

        $this->actingAs($other)
            ->get(route('files.browse', $site))
            ->assertForbidden();
    }

    public function test_the_file_list_shows_a_file(): void
    {
        $owner = User::factory()->create(['role' => 'operator']);
        $site = $this->site($owner, 'example.com');
        $this->mockFiles(function (Mockery\MockInterface $files) {
            $files->shouldReceive('list')->once()->with('example.com', 'public_html')->andReturn([
                ['name' => 'index.php', 'is_dir' => false, 'is_link' => false, 'size' => 20, 'modified' => 1700000000],
            ]);
        });

        $this->actingAs($owner)
            ->get(route('files.browse', ['website' => $site, 'path' => 'public_html']))
            ->assertOk()
            ->assertSee('index.php')
            ->assertSee('File manager');
    }

    public function test_an_upload_is_written_to_the_site(): void
    {
        $owner = User::factory()->create(['role' => 'operator']);
        $site = $this->site($owner, 'example.com');

        $this->mockFiles(function (Mockery\MockInterface $files) {
            $files->shouldReceive('write')->once()
                ->with('example.com', 'public_html/hello.txt', 'hello world', false)
                ->andReturnNull();
        });

        $this->actingAs($owner)
            ->post(route('files.upload', $site), [
                'path' => 'public_html',
                'file' => UploadedFile::fake()->createWithContent('hello.txt', 'hello world'),
            ])
            ->assertRedirect(route('files.browse', ['website' => $site, 'path' => 'public_html']))
            ->assertSessionHas('status');
    }

    public function test_a_path_with_two_dots_is_refused(): void
    {
        $owner = User::factory()->create(['role' => 'operator']);
        $site = $this->site($owner, 'example.com');

        $this->mockFiles(function (Mockery\MockInterface $files) {
            $files->shouldNotReceive('delete');
        });

        $this->actingAs($owner)
            ->from(route('files.browse', $site))
            ->post(route('files.delete', $site), ['path' => '../secret.txt'])
            ->assertSessionHasErrors('path');
    }

    public function test_a_text_file_opens_in_the_editor(): void
    {
        $owner = User::factory()->create(['role' => 'operator']);
        $site = $this->site($owner, 'example.com');

        $this->mockFiles(function (Mockery\MockInterface $files) {
            $files->shouldReceive('read')->once()
                ->with('example.com', 'public_html/index.php')
                ->andReturn('<h1>Hello world</h1>');
        });

        $this->actingAs($owner)
            ->get(route('files.edit', ['website' => $site, 'path' => 'public_html/index.php']))
            ->assertOk()
            ->assertSee('Hello world')
            ->assertSee('Save file');
    }

    public function test_a_text_file_can_be_saved(): void
    {
        $owner = User::factory()->create(['role' => 'operator']);
        $site = $this->site($owner, 'example.com');

        $this->mockFiles(function (Mockery\MockInterface $files) {
            $files->shouldReceive('write')->once()
                ->with('example.com', 'public_html/index.php', 'new text')
                ->andReturnNull();
        });

        $this->actingAs($owner)
            ->post(route('files.save', $site), [
                'path' => 'public_html/index.php',
                'content' => 'new text',
            ])
            ->assertRedirect(route('files.browse', ['website' => $site, 'path' => 'public_html']))
            ->assertSessionHas('status');
    }

    public function test_a_file_can_be_renamed(): void
    {
        $owner = User::factory()->create(['role' => 'operator']);
        $site = $this->site($owner, 'example.com');

        $this->mockFiles(function (Mockery\MockInterface $files) {
            $files->shouldReceive('rename')->once()
                ->with('example.com', 'public_html/a.txt', 'public_html/b.txt')
                ->andReturnNull();
        });

        $this->actingAs($owner)
            ->post(route('files.rename', $site), [
                'path' => 'public_html/a.txt',
                'name' => 'b.txt',
            ])
            ->assertRedirect(route('files.browse', ['website' => $site, 'path' => 'public_html']));
    }

    public function test_the_picker_opens_the_only_site_directly(): void
    {
        $owner = User::factory()->create(['role' => 'operator']);
        $site = $this->site($owner, 'example.com');

        $this->actingAs($owner)
            ->get(route('files.index'))
            ->assertRedirect(route('files.browse', $site));
    }

    private function site(User $owner, string $domain): Website
    {
        return Website::create([
            'domain' => $domain,
            'document_root' => "/var/www/{$domain}/public_html",
            'user_id' => $owner->id,
        ]);
    }

    private function mockFiles(callable $expectations): void
    {
        $files = Mockery::mock(SiteFiles::class);
        $expectations($files);
        $this->app->instance(SiteFiles::class, $files);
    }
}
