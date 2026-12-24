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

    public function test_several_files_are_uploaded_at_once(): void
    {
        $owner = User::factory()->create(['role' => 'operator']);
        $site = $this->site($owner, 'example.com');

        $this->mockFiles(function (Mockery\MockInterface $files) {
            $files->shouldReceive('write')->once()
                ->with('example.com', 'public_html/a.txt', 'one', false)->andReturnNull();
            $files->shouldReceive('write')->once()
                ->with('example.com', 'public_html/b.txt', 'two', false)->andReturnNull();
        });

        $this->actingAs($owner)
            ->post(route('files.upload', $site), [
                'path' => 'public_html',
                'files' => [
                    UploadedFile::fake()->createWithContent('a.txt', 'one'),
                    UploadedFile::fake()->createWithContent('b.txt', 'two'),
                ],
            ])
            ->assertRedirect(route('files.browse', ['website' => $site, 'path' => 'public_html']))
            ->assertSessionHas('status', '2 files are uploaded.');
    }

    public function test_an_upload_without_a_file_is_refused(): void
    {
        $owner = User::factory()->create(['role' => 'operator']);
        $site = $this->site($owner, 'example.com');

        $this->mockFiles(function (Mockery\MockInterface $files) {
            $files->shouldNotReceive('write');
        });

        $this->actingAs($owner)
            ->from(route('files.browse', $site))
            ->post(route('files.upload', $site), ['path' => 'public_html'])
            ->assertSessionHasErrors('files');
    }

    public function test_a_new_empty_file_opens_in_the_editor(): void
    {
        $owner = User::factory()->create(['role' => 'operator']);
        $site = $this->site($owner, 'example.com');

        $this->mockFiles(function (Mockery\MockInterface $files) {
            $files->shouldReceive('write')->once()
                ->with('example.com', 'public_html/notes.txt', '', false)->andReturnNull();
        });

        $this->actingAs($owner)
            ->post(route('files.new', $site), ['path' => 'public_html', 'name' => 'notes.txt'])
            ->assertRedirect(route('files.edit', ['website' => $site, 'path' => 'public_html/notes.txt']))
            ->assertSessionHas('status', 'The file notes.txt is created.');
    }

    public function test_an_image_preview_shows_the_image(): void
    {
        $owner = User::factory()->create(['role' => 'operator']);
        $site = $this->site($owner, 'example.com');
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=');

        $this->mockFiles(function (Mockery\MockInterface $files) use ($png) {
            $files->shouldReceive('download')->once()
                ->with('example.com', 'public_html/logo.png')
                ->andReturn($png);
        });

        $this->actingAs($owner)
            ->get(route('files.preview', ['website' => $site, 'path' => 'public_html/logo.png']))
            ->assertOk()
            ->assertSee('data:image/png;base64,'.base64_encode($png), false)
            ->assertSee('Download');
    }

    public function test_a_non_image_file_is_not_previewed(): void
    {
        $owner = User::factory()->create(['role' => 'operator']);
        $site = $this->site($owner, 'example.com');

        $this->mockFiles(function (Mockery\MockInterface $files) {
            $files->shouldNotReceive('download');
        });

        $this->actingAs($owner)
            ->get(route('files.preview', ['website' => $site, 'path' => 'public_html/index.php']))
            ->assertRedirect(route('files.browse', ['website' => $site, 'path' => 'public_html']))
            ->assertSessionHas('error');
    }

    public function test_a_large_image_is_not_previewed(): void
    {
        $owner = User::factory()->create(['role' => 'operator']);
        $site = $this->site($owner, 'example.com');

        $this->mockFiles(function (Mockery\MockInterface $files) {
            $files->shouldReceive('download')->once()->andReturn(str_repeat('x', 5242881));
        });

        $this->actingAs($owner)
            ->get(route('files.preview', ['website' => $site, 'path' => 'public_html/big.png']))
            ->assertRedirect(route('files.browse', ['website' => $site, 'path' => 'public_html']))
            ->assertSessionHas('error', 'This image is larger than 5 MB. Download it to look at it.');
    }

    public function test_the_list_can_be_sorted_by_size(): void
    {
        $owner = User::factory()->create(['role' => 'operator']);
        $site = $this->site($owner, 'example.com');

        $this->mockFiles(function (Mockery\MockInterface $files) {
            $files->shouldReceive('list')->once()->andReturn([
                ['name' => 'small.txt', 'is_dir' => false, 'is_link' => false, 'size' => 10, 'modified' => 1700000000],
                ['name' => 'big.txt', 'is_dir' => false, 'is_link' => false, 'size' => 900, 'modified' => 1700000000],
            ]);
        });

        $this->actingAs($owner)
            ->get(route('files.browse', ['website' => $site, 'sort' => 'size', 'dir' => 'desc']))
            ->assertOk()
            ->assertSeeInOrder(['big.txt', 'small.txt']);
    }

    public function test_a_file_can_be_zipped_and_an_image_shows_a_preview_button(): void
    {
        $owner = User::factory()->create(['role' => 'operator']);
        $site = $this->site($owner, 'example.com');

        $this->mockFiles(function (Mockery\MockInterface $files) {
            $files->shouldReceive('list')->once()->andReturn([
                ['name' => 'photo.jpg', 'is_dir' => false, 'is_link' => false, 'size' => 10, 'modified' => 1700000000],
            ]);
            $files->shouldReceive('archive')->once()
                ->with('example.com', 'public_html/photo.jpg', 'photo.jpg.zip')->andReturnNull();
        });

        $this->actingAs($owner)
            ->get(route('files.browse', ['website' => $site, 'path' => 'public_html']))
            ->assertOk()
            ->assertSee('Preview')
            ->assertSee('photo.jpg.zip');

        $this->actingAs($owner)
            ->post(route('files.archive', $site), ['path' => 'public_html/photo.jpg', 'name' => 'photo.jpg.zip'])
            ->assertSessionHas('status');
    }

    public function test_hidden_files_are_shown_by_default_and_can_be_hidden(): void
    {
        $owner = User::factory()->create(['role' => 'operator']);
        $site = $this->site($owner, 'example.com');
        $this->mockFiles(function (Mockery\MockInterface $files) {
            $files->shouldReceive('list')->andReturn([
                ['name' => '.htaccess', 'is_dir' => false, 'is_link' => false, 'size' => 40, 'modified' => 1700000000],
                ['name' => '.env', 'is_dir' => false, 'is_link' => false, 'size' => 30, 'modified' => 1700000000],
                ['name' => 'index.php', 'is_dir' => false, 'is_link' => false, 'size' => 20, 'modified' => 1700000000],
            ]);
        });

        $this->actingAs($owner)
            ->get(route('files.browse', ['website' => $site, 'path' => 'public_html']))
            ->assertOk()
            ->assertSee('index.php')
            ->assertSee('.htaccess')
            ->assertSee('.env')
            ->assertSee('Hide hidden files');

        $this->actingAs($owner)
            ->get(route('files.browse', ['website' => $site, 'path' => 'public_html', 'hidden' => 0]))
            ->assertOk()
            ->assertSee('index.php')
            ->assertDontSee('.htaccess')
            ->assertDontSee('.env')
            ->assertSee('Show hidden files');
    }

    public function test_several_files_are_removed_at_once(): void
    {
        $owner = User::factory()->create(['role' => 'operator']);
        $site = $this->site($owner, 'example.com');

        $this->mockFiles(function (Mockery\MockInterface $files) {
            $files->shouldReceive('delete')->once()
                ->with('example.com', 'public_html/a.txt')->andReturnNull();
            $files->shouldReceive('delete')->once()
                ->with('example.com', 'public_html/b.txt')->andReturnNull();
        });

        $this->actingAs($owner)
            ->post(route('files.bulk', $site), [
                'action' => 'delete',
                'path' => 'public_html',
                'paths' => ['public_html/a.txt', 'public_html/b.txt'],
            ])
            ->assertRedirect(route('files.browse', ['website' => $site, 'path' => 'public_html']))
            ->assertSessionHas('status', '2 items are removed.');
    }

    public function test_selected_files_are_zipped_into_one_archive(): void
    {
        $owner = User::factory()->create(['role' => 'operator']);
        $site = $this->site($owner, 'example.com');

        $this->mockFiles(function (Mockery\MockInterface $files) {
            $files->shouldReceive('archiveMany')->once()
                ->with('example.com', 'public_html', ['public_html/a.txt', 'public_html/b.txt'], 'bundle.zip')
                ->andReturnNull();
        });

        $this->actingAs($owner)
            ->post(route('files.bulk', $site), [
                'action' => 'zip',
                'path' => 'public_html',
                'name' => 'bundle.zip',
                'paths' => ['public_html/a.txt', 'public_html/b.txt'],
            ])
            ->assertRedirect(route('files.browse', ['website' => $site, 'path' => 'public_html']))
            ->assertSessionHas('status', 'The archive bundle.zip is ready.');
    }

    public function test_a_bulk_zip_refuses_items_from_another_folder(): void
    {
        $owner = User::factory()->create(['role' => 'operator']);
        $site = $this->site($owner, 'example.com');

        $this->mockFiles(function (Mockery\MockInterface $files) {
            $files->shouldNotReceive('archiveMany');
        });

        $this->actingAs($owner)
            ->from(route('files.browse', ['website' => $site, 'path' => 'public_html']))
            ->post(route('files.bulk', $site), [
                'action' => 'zip',
                'path' => 'public_html',
                'name' => 'bundle.zip',
                'paths' => ['other/a.txt'],
            ])
            ->assertSessionHasErrors('paths');
    }

    public function test_text_inside_files_can_be_searched(): void
    {
        $owner = User::factory()->create(['role' => 'operator']);
        $site = $this->site($owner, 'example.com');

        $this->mockFiles(function (Mockery\MockInterface $files) {
            $files->shouldReceive('searchContent')->once()
                ->with('example.com', 'hello')
                ->andReturn([
                    ['name' => 'public_html/index.php', 'path' => 'public_html/index.php', 'line' => 12, 'snippet' => 'echo "hello world";'],
                ]);
        });

        $this->actingAs($owner)
            ->get(route('files.search', ['website' => $site, 'q' => 'hello', 'mode' => 'content']))
            ->assertOk()
            ->assertSee('public_html/index.php')
            ->assertSee('hello world')
            ->assertSee('Line');
    }

    public function test_the_tree_endpoint_shows_hidden_files_by_default(): void
    {
        $owner = User::factory()->create(['role' => 'operator']);
        $site = $this->site($owner, 'example.com');
        $this->mockFiles(function (Mockery\MockInterface $files) {
            $files->shouldReceive('list')->once()->with('example.com', 'public_html')->andReturn([
                ['name' => '.htaccess', 'is_dir' => false, 'is_link' => false, 'size' => 40, 'modified' => 1700000000],
                ['name' => '.env', 'is_dir' => false, 'is_link' => false, 'size' => 30, 'modified' => 1700000000],
                ['name' => 'index.php', 'is_dir' => false, 'is_link' => false, 'size' => 20, 'modified' => 1700000000],
            ]);
        });

        $this->actingAs($owner)
            ->getJson(route('files.tree', ['website' => $site, 'path' => 'public_html']))
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonCount(3, 'items')
            ->assertJsonFragment(['name' => '.htaccess', 'path' => 'public_html/.htaccess'])
            ->assertJsonFragment(['name' => '.env', 'path' => 'public_html/.env']);
    }

    public function test_the_tree_endpoint_hides_hidden_files_when_asked(): void
    {
        $owner = User::factory()->create(['role' => 'operator']);
        $site = $this->site($owner, 'example.com');
        $this->mockFiles(function (Mockery\MockInterface $files) {
            $files->shouldReceive('list')->once()->with('example.com', 'public_html')->andReturn([
                ['name' => '.htaccess', 'is_dir' => false, 'is_link' => false, 'size' => 40, 'modified' => 1700000000],
                ['name' => 'index.php', 'is_dir' => false, 'is_link' => false, 'size' => 20, 'modified' => 1700000000],
            ]);
        });

        $this->actingAs($owner)
            ->getJson(route('files.tree', ['website' => $site, 'path' => 'public_html', 'hidden' => 0]))
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.path', 'public_html/index.php')
            ->assertJsonMissing(['name' => '.htaccess']);
    }

    public function test_the_open_endpoint_returns_text_content(): void
    {
        $owner = User::factory()->create(['role' => 'operator']);
        $site = $this->site($owner, 'example.com');
        $this->mockFiles(function (Mockery\MockInterface $files) {
            $files->shouldReceive('read')->once()
                ->with('example.com', 'public_html/index.php')
                ->andReturn("line one\nline two");
        });

        $this->actingAs($owner)
            ->getJson(route('files.open', ['website' => $site, 'path' => 'public_html/index.php']))
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('type', 'text')
            ->assertJsonPath('content', "line one\nline two");
    }

    public function test_the_open_endpoint_refuses_binary_content(): void
    {
        $owner = User::factory()->create(['role' => 'operator']);
        $site = $this->site($owner, 'example.com');
        $this->mockFiles(function (Mockery\MockInterface $files) {
            $files->shouldReceive('read')->once()
                ->with('example.com', 'public_html/data.bin')
                ->andReturn("abc\0def");
        });

        $this->actingAs($owner)
            ->getJson(route('files.open', ['website' => $site, 'path' => 'public_html/data.bin']))
            ->assertStatus(422)
            ->assertJsonPath('ok', false);
    }

    public function test_the_open_endpoint_returns_an_image(): void
    {
        $owner = User::factory()->create(['role' => 'operator']);
        $site = $this->site($owner, 'example.com');
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=');
        $this->mockFiles(function (Mockery\MockInterface $files) use ($png) {
            $files->shouldReceive('download')->once()
                ->with('example.com', 'public_html/logo.png')
                ->andReturn($png);
        });

        $this->actingAs($owner)
            ->getJson(route('files.open', ['website' => $site, 'path' => 'public_html/logo.png']))
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('type', 'image')
            ->assertJsonPath('mime', 'image/png');
    }

    public function test_saving_with_json_returns_the_saved_path(): void
    {
        $owner = User::factory()->create(['role' => 'operator']);
        $site = $this->site($owner, 'example.com');
        $this->mockFiles(function (Mockery\MockInterface $files) {
            $files->shouldReceive('write')->once()
                ->with('example.com', 'public_html/index.php', 'new text')
                ->andReturnNull();
        });

        $this->actingAs($owner)
            ->postJson(route('files.save', $site), [
                'path' => 'public_html/index.php',
                'content' => 'new text',
            ])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('path', 'public_html/index.php')
            ->assertJsonPath('parent', 'public_html');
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
