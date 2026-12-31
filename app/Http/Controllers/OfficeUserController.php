<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * "Pengguna Kantor": accounts of office people (admin, marketing, HRD, key generator,
 * superadmin). Superadmin only. Kasir outlet accounts and karyawan (absen) are not here.
 */
class OfficeUserController extends Controller
{
    /** @var array<string, string> users.outlet => label */
    public const ROLES = [
        'admin' => 'Admin',
        'marketing' => 'Marketing',
        User::OUTLET_HRD => 'HRD',
        User::OUTLET_KEY_GENERATOR => 'Key Generator',
        'superadmin' => 'Superadmin',
    ];

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'peran' => ['nullable', Rule::in(array_keys(self::ROLES))],
            'cari' => ['nullable', 'string', 'max:100'],
            'edit' => ['nullable', 'integer'],
        ]);

        $users = $this->office()
            ->when($filters['peran'] ?? null, fn (Builder $q, string $role) => $q->where('outlet', $role))
            ->when($filters['cari'] ?? null, fn (Builder $q, string $term) => $q->where(fn (Builder $w) => $w
                ->where('name', 'like', "%{$term}%")
                ->orWhere('email', 'like', "%{$term}%")))
            ->orderByDesc('is_active')
            ->orderBy('name')
            ->get();

        return view('dashboard.office-users', [
            'users' => $users,
            'editing' => isset($filters['edit']) ? $this->office()->findOrFail($filters['edit']) : null,
            'roles' => self::ROLES,
            'filters' => $filters,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate($this->rules(null));

        $user = User::create([
            'name' => $data['name'],
            'email' => strtolower($data['email']),
            'phone' => $data['phone'] ?? null,
            'outlet' => $data['outlet'],
            'role' => null,
            'password' => $data['password'],
            'is_active' => $request->boolean('is_active'),
        ]);

        return redirect()->route('office-users.index')->with('status', "Akun {$user->name} sudah dibuat.");
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $this->ensureOffice($user);
        $active = $request->boolean('is_active');

        $data = validator($request->all(), $this->rules($user))
            ->after(function (Validator $v) use ($request, $user, $active): void {
                $stillSuperadmin = $request->input('outlet') === 'superadmin' && $active;
                if ($user->is($request->user()) && ! $stillSuperadmin) {
                    $v->errors()->add('outlet', 'Akunmu sendiri harus tetap superadmin dan aktif.');
                } elseif ($user->outlet === 'superadmin' && ! $stillSuperadmin && $this->lastSuperadmin($user)) {
                    $v->errors()->add('outlet', 'Harus ada minimal satu superadmin yang aktif.');
                }
            })
            ->validate();

        $user->fill([
            'name' => $data['name'],
            'email' => strtolower($data['email']),
            'phone' => $data['phone'] ?? null,
            'outlet' => $data['outlet'],
            'is_active' => $active,
        ]);
        if (! empty($data['password'])) {
            $user->password = $data['password'];
        }
        $user->save();

        return redirect()->route('office-users.index')->with('status', "Akun {$user->name} sudah diubah.");
    }

    public function toggle(Request $request, User $user): RedirectResponse
    {
        $this->ensureOffice($user);

        if ($user->is($request->user())) {
            return back()->withErrors(['toggle' => 'Akunmu sendiri tidak bisa dinonaktifkan.']);
        }
        if ($user->is_active !== false && $user->outlet === 'superadmin' && $this->lastSuperadmin($user)) {
            return back()->withErrors(['toggle' => 'Harus ada minimal satu superadmin yang aktif.']);
        }

        $user->is_active = $user->is_active === false;
        $user->save();

        return back()->with('status', "Akun {$user->name} ".($user->is_active ? 'diaktifkan lagi.' : 'dinonaktifkan.'));
    }

    /**
     * Office accounts only: a role in users.outlet and not a karyawan.
     *
     * @return Builder<User>
     */
    private function office(): Builder
    {
        return User::query()
            ->whereIn('outlet', array_keys(self::ROLES))
            ->where(fn (Builder $q) => $q->whereNull('role')->orWhere('role', '!=', User::ROLE_KARYAWAN));
    }

    private function ensureOffice(User $user): void
    {
        abort_unless($this->office()->whereKey($user->id)->exists(), 404);
    }

    private function lastSuperadmin(User $user): bool
    {
        return ! $this->office()
            ->where('outlet', 'superadmin')
            ->where(fn (Builder $q) => $q->where('is_active', true)->orWhereNull('is_active'))
            ->whereKeyNot($user->id)
            ->exists();
    }

    /**
     * @return array<string, mixed>
     */
    private function rules(?User $user): array
    {
        return [
            'name' => ['required', 'string', 'max:255', Rule::unique('users', 'name')->ignore($user)],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user)],
            'phone' => ['nullable', 'string', 'max:30'],
            'outlet' => ['required', Rule::in(array_keys(self::ROLES))],
            'password' => [$user ? 'nullable' : 'required', 'string', 'min:8', 'confirmed'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
