<?php

namespace App\Console\Commands;

use App\Services\WordPressInventory;
use Illuminate\Console\Command;

class WpAudit extends Command
{
    protected $signature = 'panel:wp-audit';

    protected $description = 'Queue a WordPress core and plugin version read for every site';

    public function handle(WordPressInventory $audit): int
    {
        $rows = $audit->auditAll();
        $this->info($rows['queued'].' site(s) queued for a WordPress audit.');

        return self::SUCCESS;
    }
}
