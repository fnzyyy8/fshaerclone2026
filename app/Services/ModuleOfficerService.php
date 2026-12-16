<?php

namespace App\Services;

use App\Models\CalonPelanggan;
use App\Models\Project;
use App\Models\User;

/**
 * Who is the officer (`created_by`, "Nama Petugas") of an SK, SR or Gas In record.
 *
 * - Every account is the officer of the records it creates; it cannot name another account.
 * - Only a super admin may choose the officer, and only among the accounts connected to the
 *   customer's project (project_user). Without a choice the super admin is the officer.
 * - Editing keeps the officer unless a super admin changes it under the same rule.
 *
 * Used by the store / update endpoints of SkDataController, SrDataController and
 * GasInDataController (web and mobile) and by the create / edit pages.
 */
class ModuleOfficerService
{
    /**
     * Accounts a super admin may choose for a customer: the users of its project.
     *
     * @return list<array{id: int, name: string}>
     */
    public function options(?int $projectId): array
    {
        if (! $projectId) {
            return [];
        }

        return Project::find($projectId)?->users()
            ->orderBy('users.name')
            ->get(['users.id', 'users.name', 'users.full_name'])
            ->map(fn (User $user) => ['id' => $user->id, 'name' => $this->label($user)])
            ->values()
            ->all() ?? [];
    }

    /** Options for the customer of a reff ID (the super admin first), or null when the actor may not choose. */
    public function optionsFor(?User $actor, ?string $reffId): ?array
    {
        if (! $actor?->isSuperAdmin()) {
            return null;
        }

        // The super admin may always name themself (resolve() allows it), so they lead the list.
        $self = ['id' => (int) $actor->id, 'name' => $this->label($actor)];
        $others = array_filter($this->options($this->projectId($reffId)), fn (array $o) => $o['id'] !== $self['id']);

        return [$self, ...array_values($others)];
    }

    /**
     * The officer id to save, or an error message.
     *
     * @param  mixed  $requested  the `created_by` sent by the form (ignored unless the actor is a super admin)
     * @param  int|null  $current  the saved officer when editing, null when creating
     */
    public function resolve(User $actor, ?string $reffId, mixed $requested, ?int $current = null): int|string
    {
        $fallback = $current ?? (int) $actor->id;

        if (! $actor->isSuperAdmin() || $requested === null || $requested === '') {
            return $fallback;
        }

        $id = filter_var($requested, FILTER_VALIDATE_INT);
        if ($id === false) {
            return 'Petugas tidak valid.';
        }
        // A super admin may keep the saved officer or name themself without a project link.
        if ($id === $current || $id === (int) $actor->id) {
            return $id;
        }

        $allowed = array_column($this->options($this->projectId($reffId)), 'id');

        return in_array($id, $allowed, true)
            ? $id
            : 'Akun petugas harus terhubung ke proyek pelanggan ini.';
    }

    public function label(?User $user): ?string
    {
        if (! $user) {
            return null;
        }

        return trim((string) $user->full_name) !== '' ? (string) $user->full_name : (string) $user->name;
    }

    private function projectId(?string $reffId): ?int
    {
        if (! $reffId) {
            return null;
        }

        $projectId = CalonPelanggan::query()->where('reff_id_pelanggan', $reffId)->value('project_id');

        return $projectId ? (int) $projectId : null;
    }
}
