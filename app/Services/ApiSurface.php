<?php

namespace App\Services;

use App\Models\ApiToken;
use App\Models\User;

/**
 * The public API contract: one OpenAPI document built from the routes this
 * panel really serves. Partners can import it into a client generator.
 */
class ApiSurface
{
    /**
     * @return array<string, mixed>
     */
    public function openapi(): array
    {
        $paths = [];

        foreach ([
            '/accounts' => ['get' => 'List accounts', 'post' => 'Create an account'],
            '/accounts/{account}' => ['get' => 'Show an account', 'put' => 'Update an account'],
            '/websites' => ['get' => 'List sites', 'post' => 'Create a site'],
            '/websites/{website}' => ['get' => 'Show a site', 'delete' => 'Remove a site'],
            '/websites/{website}/dns' => ['get' => 'List DNS records', 'post' => 'Add a DNS record'],
            '/websites/{website}/ssl' => ['get' => 'Show the certificate', 'post' => 'Request a certificate'],
            '/websites/{website}/backups' => ['get' => 'List backups', 'post' => 'Make a backup'],
            '/mail' => ['get' => 'List mailboxes', 'post' => 'Create a mailbox'],
            '/webhooks' => ['get' => 'List webhooks', 'post' => 'Create a webhook'],
            '/events' => ['get' => 'List the event names a webhook can receive'],
        ] as $path => $methods) {
            foreach ($methods as $method => $summary) {
                $operation = [
                    'summary' => $summary,
                    'security' => [['bearerAuth' => []]],
                    'responses' => [
                        '200' => ['description' => 'Success'],
                        '401' => ['description' => 'The token is missing or not valid'],
                        '403' => ['description' => 'The token lacks the ability or the scope'],
                        '422' => ['description' => 'The input is not valid'],
                    ],
                ];

                if (in_array($method, ['post', 'put'], true)) {
                    $operation['requestBody'] = [
                        'required' => true,
                        'content' => ['application/json' => ['schema' => ['type' => 'object']]],
                    ];
                }

                $paths[$path][$method] = $operation;
            }
        }

        return [
            'openapi' => '3.1.0',
            'info' => [
                'title' => 'FreeNetly Hosting API',
                'version' => (string) config('panel.version'),
                'description' => 'Accounts, sites, DNS, SSL, mail, backups and webhooks. Use a bearer token from the panel.',
            ],
            'servers' => [['url' => url('/api/v1')]],
            'components' => [
                'securitySchemes' => [
                    'bearerAuth' => ['type' => 'http', 'scheme' => 'bearer'],
                ],
                'schemas' => [
                    'Account' => [
                        'type' => 'object',
                        'properties' => [
                            'id' => ['type' => 'integer'],
                            'name' => ['type' => 'string'],
                            'email' => ['type' => 'string', 'format' => 'email'],
                            'username' => ['type' => 'string'],
                            'role' => ['type' => 'string', 'enum' => ['admin', 'reseller', 'user']],
                            'limits' => ['type' => 'object', 'additionalProperties' => ['type' => 'object']],
                        ],
                    ],
                    'Site' => [
                        'type' => 'object',
                        'properties' => [
                            'id' => ['type' => 'integer'],
                            'domain' => ['type' => 'string'],
                            'php_version' => ['type' => 'string'],
                            'runtime' => ['type' => 'string', 'enum' => ['php', 'node', 'python']],
                            'ssl_enabled' => ['type' => 'boolean'],
                            'status' => ['type' => 'string'],
                        ],
                    ],
                    'Mailbox' => [
                        'type' => 'object',
                        'properties' => [
                            'id' => ['type' => 'integer'],
                            'email' => ['type' => 'string', 'format' => 'email'],
                            'quota_mb' => ['type' => 'integer'],
                            'used_mb' => ['type' => 'integer'],
                        ],
                    ],
                    'Problem' => [
                        'type' => 'object',
                        'properties' => [
                            'message' => ['type' => 'string'],
                            'errors' => ['type' => 'object'],
                        ],
                    ],
                ],
            ],
            'paths' => $paths,
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    /**
     * Names a webhook may subscribe to. They match the events the panel emits.
     *
     * @return array<int, string>
     */
    public function events(): array
    {
        return [
            'account.created', 'account.suspended', 'account.terminated',
            'site.created', 'site.suspended', 'site.deleted',
            'ssl.issued', 'ssl.expiring',
            'backup.completed', 'backup.failed',
            'mailbox.created', 'mailbox.full',
            'invoice.created', 'invoice.paid',
        ];
    }

    public function tokens(User $user): array
    {
        return ApiToken::query()
            ->where('user_id', $user->id)
            ->latest('id')
            ->get()
            ->map(fn (ApiToken $token): array => [
                'id' => $token->id,
                'name' => $token->name,
                'abilities' => $token->abilities,
                'scopes' => $token->scopes ?? [],
                'sandbox' => (bool) $token->sandbox,
                'lastUsedAt' => $token->last_used_at?->diffForHumans(),
            ])->values()->all();
    }
}
