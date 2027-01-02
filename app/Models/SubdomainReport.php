<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Abuse report from a visitor about a free subdomain. The admin sees these
 * in Admin -> Subdomains and can suspend or remove the subdomain.
 */
class SubdomainReport extends Model
{
    public const REASONS = [
        'phishing' => 'Phishing or fake login page',
        'fraud' => 'Scam or fraud',
        'malware' => 'Malware or harmful download',
        'impersonation' => 'Pretends to be another brand or person',
        'spam' => 'Spam or unwanted email',
        'illegal' => 'Illegal content',
        'other' => 'Something else',
    ];

    protected $fillable = [
        'domain',
        'reason',
        'details',
        'reporter_email',
        'ip',
        'status',
        'resolved_at',
    ];

    protected function casts(): array
    {
        return [
            'resolved_at' => 'datetime',
        ];
    }

    public function reasonLabel(): string
    {
        return self::REASONS[$this->reason] ?? ucfirst((string) $this->reason);
    }
}
