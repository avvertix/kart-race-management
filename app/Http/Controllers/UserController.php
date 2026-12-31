<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\DeleteUser;
use App\Actions\Fortify\CreateNewUserWithRole;
use App\Enums\Role;
use App\Features\LicencesAndEnrollments;
use App\Features\PromoCodes;
use App\Models\User;
use App\Rules\ValidRole;
use App\Support\AccountRecords;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Laravel\Pennant\Feature;

class UserController extends Controller
{
    public function __construct()
    {
        $this->authorizeResource(User::class, 'user');
    }

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $search = $request->query('search');

        $users = User::query()
            ->when($search, function ($query, $search): void {
                $query->where(function ($query) use ($search): void {
                    $query->where('name', 'LIKE', "%{$search}%")
                        ->orWhere('email', 'LIKE', "%{$search}%");
                });
            })
            ->orderBy('name')
            ->get();

        return view('user.index', [
            'users' => $users,
            'search' => $search,
        ]);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        return view('user.create', [
            'roles' => $this->availableRoles(),
        ]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request, CreateNewUserWithRole $createNewUserWithRole)
    {
        $user = $createNewUserWithRole->create($request->all());

        return redirect()->route('users.index')
            ->with('flash.banner', __(':name created.', ['name' => $user->name]));
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(User $user)
    {
        return view('user.edit', [
            'user' => $user,
            'roles' => $this->availableRoles(),
            'hasLicencesAndEnrollments' => Feature::for($user)->active(LicencesAndEnrollments::class),
            'hasPromoCodes' => Feature::for($user)->active(PromoCodes::class),
            'accountRecords' => AccountRecords::of($user->getKey()),
        ]);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, User $user)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'role' => ['required', 'string', new ValidRole],
            'licences_and_enrollments' => ['sometimes', 'boolean'],
            'promo_codes' => ['sometimes', 'boolean'],
        ]);

        $user->update([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'role' => $validated['role'],
        ]);

        if ($request->has('licences_and_enrollments')) {
            $request->boolean('licences_and_enrollments')
                ? Feature::for($user)->activate(LicencesAndEnrollments::class)
                : Feature::for($user)->deactivate(LicencesAndEnrollments::class);
        }

        if ($request->has('promo_codes')) {
            $request->boolean('promo_codes')
                ? Feature::for($user)->activate(PromoCodes::class)
                : Feature::for($user)->deactivate(PromoCodes::class);
        }

        return redirect()->route('users.index')
            ->with('flash.banner', __(':name updated.', ['name' => $validated['name']]));
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Request $request, User $user, DeleteUser $deleteUser)
    {
        if ($user->getKey() === auth()->id()) {
            return redirect()->route('users.edit', $user)
                ->with('flash.banner', __('You cannot delete your own account.'))
                ->with('flash.bannerStyle', 'danger');
        }

        if ($user->isAdmin() && User::where('role', Role::Admin->value)->count() <= 1) {
            return redirect()->route('users.edit', $user)
                ->with('flash.banner', __('You cannot delete the last administrator.'))
                ->with('flash.bannerStyle', 'danger');
        }

        $request->validate(['acknowledged' => 'nullable|string']);

        $deleteUser($user, $request->input('acknowledged'));

        return redirect()->route('users.index')
            ->with('flash.banner', __(':name deleted.', ['name' => $user->name]));
    }

    /**
     * Get available roles for users.
     *
     * @return array<string, string>
     */
    protected function availableRoles(): array
    {
        return Role::options();
    }
}
