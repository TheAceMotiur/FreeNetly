<?php

namespace App\Services;

use App\Models\SiteMember;
use App\Models\User;
use App\Models\Website;
use Illuminate\Validation\ValidationException;

/**
 * Seats: give one site to a second person with a narrow role. The owner keeps
 * billing and the account; the member gets the site tools.
 */
class SeatManager
{
    public function __construct(private readonly Auditor $audit) {}

    /**
     * @param  array<int, string>  $abilities
     */
    public function invite(Website $website, User $actor, string $email, string $role = 'developer', array $abilities = []): SiteMember
    {
        if (! $website->isVisibleTo($actor)) {
            throw ValidationException::withMessages(['email' => 'You cannot add people to this site.']);
        }

        if (! in_array($role, SiteMember::ROLES, true)) {
            throw ValidationException::withMessages(['role' => 'Use developer, designer, mail, dns or viewer.']);
        }

        $user = User::query()->where('email', $email)->first();

        if (! $user instanceof User) {
            throw ValidationException::withMessages(['email' => 'That person has no panel account yet. Ask the administrator to make one.']);
        }

        if ($user->id === $website->user_id) {
            throw ValidationException::withMessages(['email' => 'This person already owns the site.']);
        }

        if (SiteMember::query()->where('website_id', $website->id)->where('user_id', $user->id)->exists()) {
            throw ValidationException::withMessages(['email' => 'This person is already on the site.']);
        }

        $allowed = array_values(array_intersect($abilities, ['files', 'database', 'dns', 'mail', 'ssl', 'apps']));

        $member = SiteMember::query()->create([
            'website_id' => $website->id,
            'user_id' => $user->id,
            'role' => $role,
            'abilities' => $allowed === [] ? null : $allowed,
            'invited_by' => $actor->id,
        ]);

        $this->audit->record($actor, 'seat.invite', $website, ['email' => $email, 'role' => $role]);

        return $member;
    }

    public function revoke(Website $website, User $actor, int $memberId): void
    {
        if (! $website->isVisibleTo($actor)) {
            throw ValidationException::withMessages(['member' => 'You cannot change the people on this site.']);
        }

        $member = SiteMember::query()->where('website_id', $website->id)->whereKey($memberId)->first();

        if (! $member instanceof SiteMember) {
            throw ValidationException::withMessages(['member' => 'This seat does not exist.']);
        }

        $member->delete();
        $this->audit->record($actor, 'seat.revoke', $website, ['member' => $memberId]);
    }

    /**
     * @return array<string, mixed>
     */
    public function payload(Website $website): array
    {
        return [
            'roles' => SiteMember::ROLES,
            'abilities' => ['files', 'database', 'dns', 'mail', 'ssl', 'apps'],
            'rows' => SiteMember::query()
                ->where('website_id', $website->id)
                ->with('user')
                ->orderBy('id')
                ->get()
                ->map(fn (SiteMember $member): array => [
                    'id' => $member->id,
                    'email' => $member->user?->email,
                    'name' => $member->user?->name,
                    'role' => $member->role,
                    'abilities' => $member->abilities ?? [],
                ])->values(),
        ];
    }
}
