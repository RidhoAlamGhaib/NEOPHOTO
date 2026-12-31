<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Which parts of the dashboard a person may see: per role (dashboard_role_sections) and,
 * for one person, an exception either way (dashboard_user_sections). Superadmin sees all.
 * Bound as scoped (one instance per request), so the answers are read once per request.
 */
class DashboardAccess
{
    /**
     * Every part of the dashboard that can be switched on or off: key => [group, label].
     *
     * @var array<string, array{0: string, 1: string}>
     */
    public const SECTIONS = [
        'machines' => ['Booth', 'Kondisi Mesin'],
        'cgv_codes' => ['Booth', 'Sisa Kode CGV'],
        'frames_check' => ['Booth', 'Cek Frame'],
        'sales_summary' => ['Penjualan', 'Ringkasan sales, order, visitor'],
        'orders_table' => ['Penjualan', 'Tabel order + struk'],
        'customer_outlet' => ['Penjualan', 'Customer per outlet'],
        'export_orders' => ['Penjualan', 'Export order (Excel)'],
        'export_code_usage' => ['Penjualan', 'Export pemakaian kode'],
        'marketing_insights' => ['Marketing', 'Marketing Insights'],
        'key_generator' => ['Kode', 'Generate kode manual'],
        'absensi' => ['Absensi', 'Rekap absensi'],
        'absensi_monitor' => ['Absensi', 'Pantau hari ini'],
        'absensi_export' => ['Absensi', 'Export absensi'],
        'server_status' => ['Lainnya', 'Status server'],
    ];

    /** Only superadmin, never switchable: "Pengguna kantor", "Bulk kode" and this page itself. */
    public const SUPERADMIN_ONLY = ['users' => 'Pengguna kantor', 'code_batches' => 'Bulk kode', 'access' => 'Hak akses dashboard'];

    /** The parts shown on the /dashboard page itself (the rest are their own pages or downloads). */
    public const ON_DASHBOARD = [
        'machines', 'cgv_codes', 'marketing_insights', 'key_generator', 'sales_summary', 'orders_table',
        'customer_outlet', 'server_status',
    ];

    /**
     * Roles set on this page (users.outlet). Superadmin is not here: it always sees all.
     *
     * @var array<string, string>
     */
    public const ROLES = [
        'admin' => 'Admin',
        'marketing' => 'Marketing',
        User::OUTLET_HRD => 'HRD',
        User::OUTLET_KEY_GENERATOR => 'Key Generator',
    ];

    /** @var array<string, array<string, bool>> role => [section => true] */
    private ?array $roleSections = null;

    /** @var array<int, array<string, bool>> user id => [section => allowed] */
    private array $userSections = [];

    public function allows(User $user, string $section): bool
    {
        if (! $user->isOffice()) {
            return false;
        }
        if ($user->isSuperadmin()) {
            return true;
        }
        if (! isset(self::SECTIONS[$section])) {
            return false;
        }

        $own = $this->userSections[$user->id] ??= DB::table('dashboard_user_sections')
            ->where('user_id', $user->id)
            ->pluck('allowed', 'section')
            ->map(fn ($allowed): bool => (bool) $allowed)
            ->all();
        if (array_key_exists($section, $own)) {
            return $own[$section];
        }

        return isset($this->roles()[$user->outlet][$section]);
    }

    /**
     * Sections ticked per role, for the page "Hak Akses Dashboard".
     *
     * @return array<string, list<string>>
     */
    public function roleMatrix(): array
    {
        $out = array_fill_keys(array_keys(self::ROLES), []);
        foreach ($this->roles() as $role => $sections) {
            if (isset($out[$role])) {
                $out[$role] = array_keys($sections);
            }
        }

        return $out;
    }

    /**
     * Replace every role's ticks. Unknown roles and sections are ignored.
     *
     * @param  array<string, list<string>>  $matrix
     */
    public function saveRoleMatrix(array $matrix): void
    {
        $now = now();
        $rows = [];
        foreach (array_keys(self::ROLES) as $role) {
            foreach (array_unique($matrix[$role] ?? []) as $section) {
                if (isset(self::SECTIONS[$section])) {
                    $rows[] = ['role' => $role, 'section' => $section, 'created_at' => $now, 'updated_at' => $now];
                }
            }
        }

        DB::transaction(function () use ($rows): void {
            DB::table('dashboard_role_sections')->delete();
            if ($rows !== []) {
                DB::table('dashboard_role_sections')->insert($rows);
            }
        });
        $this->roleSections = null;
    }

    /**
     * Exceptions for one person, newest first, with the person's name and role.
     *
     * @return Collection<int, object{id: int, user_id: int, section: string, allowed: int|bool, name: string, outlet: ?string}>
     */
    public function exceptions(): Collection
    {
        return DB::table('dashboard_user_sections')
            ->join('users', 'users.id', '=', 'dashboard_user_sections.user_id')
            ->orderByDesc('dashboard_user_sections.id')
            ->get(['dashboard_user_sections.id', 'user_id', 'section', 'allowed', 'users.name', 'users.outlet']);
    }

    public function setException(User $user, string $section, bool $allowed): void
    {
        DB::table('dashboard_user_sections')->updateOrInsert(
            ['user_id' => $user->id, 'section' => $section],
            ['allowed' => $allowed, 'created_at' => now(), 'updated_at' => now()],
        );
        unset($this->userSections[$user->id]);
    }

    public function removeException(int $id): void
    {
        DB::table('dashboard_user_sections')->where('id', $id)->delete();
        $this->userSections = [];
    }

    /**
     * Can this person see at least one part of the /dashboard page?
     */
    public function seesDashboard(User $user): bool
    {
        foreach (self::ON_DASHBOARD as $section) {
            if ($this->allows($user, $section)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array<string, array<string, bool>>
     */
    private function roles(): array
    {
        if ($this->roleSections === null) {
            $this->roleSections = [];
            foreach (DB::table('dashboard_role_sections')->get(['role', 'section']) as $row) {
                $this->roleSections[$row->role][$row->section] = true;
            }
        }

        return $this->roleSections;
    }
}
