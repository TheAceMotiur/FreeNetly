<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * White-label details for a reseller client area: company name, colour, panel
 * host, nameservers and a logo link.
 */
class Branding
{
    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function save(User $actor, array $data, ?User $target = null): array
    {
        $target ??= $actor;

        if (! $actor->isAdmin() && $actor->id !== $target->id) {
            throw ValidationException::withMessages(['branding' => 'You can change your own branding only.']);
        }

        $color = (string) ($data['brand_color'] ?? '');

        if ($color !== '' && preg_match('/^#[0-9a-f]{6}$/i', $color) !== 1) {
            throw ValidationException::withMessages(['brand_color' => 'Use a colour like #0f766e.']);
        }

        $target->forceFill([
            'company_name' => $this->clean($data['company'] ?? null),
            'support_email' => $this->clean($data['support_email'] ?? null),
            'brand_color' => $color !== '' ? $color : $target->brand_color,
            'panel_domain' => $this->clean($data['panel_domain'] ?? null),
            'ns1' => $this->clean($data['ns1'] ?? null),
            'ns2' => $this->clean($data['ns2'] ?? null),
            'brand_logo' => $this->clean($data['brand_logo'] ?? null),
        ])->save();

        return $this->payload($target);
    }

    /**
     * @return array<string, mixed>
     */
    public function payload(User $user): array
    {
        return [
            'company' => $user->company_name ?? (string) config('panel.name', 'FreeNetly'),
            'supportEmail' => $user->support_email,
            'brandColor' => $user->brand_color ?: '#0f766e',
            'panelDomain' => $user->panel_domain,
            'logo' => $user->brand_logo,
            'ns1' => $user->ns1,
            'ns2' => $user->ns2,
        ];
    }

    private function clean(mixed $value): ?string
    {
        $text = trim((string) $value);

        return $text === '' ? null : $text;
    }
}
