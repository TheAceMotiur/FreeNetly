<?php

use App\Enums\ResourceStatus;
use App\Models\AccountTransfer;
use App\Models\HostTask;
use App\Models\MailAccount;
use App\Models\MailMigration;
use App\Models\User;
use App\Models\Website;
use App\Models\WebsiteBackup;
use App\Services\MailMigrator;
use App\Services\StackManager;
use Illuminate\Support\Facades\File;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    app(StackManager::class)->install();

    $this->admin = User::factory()->admin()->create();
    $this->owner = User::factory()->create();
});

afterEach(function () {
    File::deleteDirectory(storage_path('app/private/test-follow-ups'));
});

function followUpDir(string $name): string
{
    $path = storage_path('app/private/test-follow-ups/'.$name);

    if (! is_dir($path)) {
        mkdir($path, 0755, true);
    }

    return $path;
}

it('runs one action for many sites', function () {
    $first = followUpDir('bulk-a');
    $second = followUpDir('bulk-b');
    file_put_contents($first.'/index.php', 'a');
    file_put_contents($second.'/index.php', 'b');

    $a = Website::factory()->create(['user_id' => $this->owner->id, 'document_root' => $first]);
    $b = Website::factory()->create(['user_id' => $this->owner->id, 'document_root' => $second]);

    $this->actingAs($this->owner)
        ->post('/websites/bulk', ['action' => 'suspend', 'ids' => [$a->id, $b->id]])
        ->assertRedirect();

    expect($a->fresh()->status)->toBe(ResourceStatus::Suspended)
        ->and($b->fresh()->status)->toBe(ResourceStatus::Suspended);

    $this->actingAs($this->owner)
        ->post('/websites/bulk', ['action' => 'backup', 'ids' => [$a->id, $b->id]])
        ->assertRedirect();

    expect(WebsiteBackup::query()->count())->toBe(2);
});

it('keeps other sites out of a bulk action', function () {
    $other = User::factory()->create();
    $mine = Website::factory()->create(['user_id' => $this->owner->id]);
    $theirs = Website::factory()->create(['user_id' => $other->id]);

    $this->actingAs($this->owner)
        ->post('/websites/bulk', ['action' => 'suspend', 'ids' => [$mine->id, $theirs->id]])
        ->assertRedirect();

    expect($mine->fresh()->status)->toBe(ResourceStatus::Suspended)
        ->and($theirs->fresh()->status)->toBe(ResourceStatus::Active);
});

it('shows what a staging push would change', function () {
    $live = followUpDir('live');
    $stage = followUpDir('stage');
    file_put_contents($live.'/index.php', 'live');
    file_put_contents($live.'/old.txt', 'gone');
    file_put_contents($stage.'/index.php', 'a longer staging file');
    file_put_contents($stage.'/new.txt', 'new');

    $liveSite = Website::factory()->create(['user_id' => $this->owner->id, 'document_root' => $live]);
    $staging = Website::factory()->create([
        'user_id' => $this->owner->id,
        'document_root' => $stage,
        'staging_of' => $liveSite->id,
    ]);

    $this->actingAs($this->owner)
        ->post('/websites/'.$staging->id.'/staging/preview')
        ->assertRedirect()
        ->assertSessionHas('dryRun');

    $lines = implode(' ', session('dryRun'));

    expect($lines)->toContain('1 file(s) are new')
        ->and($lines)->toContain('would remove')
        ->and($lines)->toContain('changed: index.php');
});

it('compares a mail copy with the old mailbox and can continue it', function () {
    $account = MailAccount::factory()->create(['user_id' => $this->owner->id]);
    $migration = MailMigration::query()->create([
        'user_id' => $this->owner->id,
        'mail_account_id' => $account->id,
        'source_host' => 'mail.old.test',
        'source_port' => 993,
        'source_user' => 'old@old.test',
        'source_password' => 'secret',
        'status' => 'done',
        'messages' => 90,
        'expected_messages' => 100,
        'started_at' => now(),
    ]);

    expect(app(MailMigrator::class)->progress($migration))->toBe(90);

    $this->actingAs($this->owner)->post('/mail/migrations/'.$migration->id.'/verify')->assertRedirect();
    expect($migration->fresh()->status)->toBe('mismatch');

    $migration->forceFill(['messages' => 100])->save();

    $this->actingAs($this->owner)->post('/mail/migrations/'.$migration->id.'/verify')->assertRedirect();
    expect($migration->fresh()->status)->toBe('verified');

    $migration->forceFill(['status' => 'failed'])->save();

    $this->actingAs($this->owner)->post('/mail/migrations/'.$migration->id.'/resume')->assertRedirect();

    expect($migration->fresh()->status)->toBe('queued')
        ->and(HostTask::query()->where('kind', 'mail')->where('label', 'like', 'Copy more mail%')->exists())->toBeTrue();
});

it('moves a client to another reseller after a check', function () {
    $reseller = User::factory()->create(['role' => 'reseller']);
    $target = User::factory()->create(['role' => 'reseller']);
    $client = User::factory()->create(['parent_id' => $reseller->id]);

    $this->actingAs($reseller)
        ->post('/reseller/clients/'.$client->id.'/move/preview', ['to_user_id' => $target->id])
        ->assertRedirect()
        ->assertSessionHas('dryRun');

    $this->actingAs($reseller)
        ->post('/reseller/clients/'.$client->id.'/move', ['to_user_id' => $target->id])
        ->assertRedirect();

    $transfer = AccountTransfer::query()->where('user_id', $client->id)->latest('id')->first();

    expect($client->fresh()->parent_id)->toBe($target->id)
        ->and($transfer)->not->toBeNull()
        ->and($transfer->mode)->toBe('reseller')
        ->and($transfer->status)->toBe('done');
});

it('shows the move panel on the client page', function () {
    $reseller = User::factory()->create(['role' => 'reseller']);
    $client = User::factory()->create(['parent_id' => $reseller->id]);
    User::factory()->create(['role' => 'reseller']);

    $this->actingAs($reseller)
        ->get('/reseller/clients/'.$client->id)
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('reseller/ClientShow')
            ->has('resellers')
            ->where('parent', $reseller->email));
});

it('asks an administrator for a second factor when the policy is on', function () {
    config(['panel.security.force_admin_2fa' => true]);

    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)->get('/websites')->assertRedirect('/account');

    $admin->forceFill([
        'two_factor_secret' => 'secret',
        'two_factor_confirmed_at' => now(),
    ])->save();

    $this->actingAs($admin->fresh())->get('/websites')->assertOk();
});
