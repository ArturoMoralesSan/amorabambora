<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class RoleController extends Controller
{
    public function index(Request $request)
    {
        $roles = Role::withCount('users')
            ->when($request->search, function ($query, $search) {
                $query->where(
                    'name',
                    'like',
                    "%{$search}%"
                );
            })
            ->where('guard_name', 'web')
            ->orderBy('name')
            ->paginate(10)
            ->withQueryString();

        return Inertia::render('admin/roles/Index', [
            'roles' => $roles,
            'filters' => [
                'search' => $request->search,
            ],
        ]);
    }

    public function create()
    {
        return Inertia::render(
            'admin/roles/Create',
            [
                'permissions' => Permission::where(
                    'guard_name',
                    'web'
                )
                    ->orderBy('name')
                    ->get(),
            ]
        );
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => [
                'required',
                'string',
                'max:255',
                'unique:roles,name',
            ],
            'permissions' => [
                'nullable',
                'array',
            ],
            'permissions.*' => [
                'exists:permissions,name',
            ],
        ]);

        $role = Role::create([
            'name' => $validated['name'],
            'guard_name' => 'web',
        ]);

        $role->syncPermissions(
            $validated['permissions'] ?? []
        );

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Rol creado correctamente.',
        ]);

        return to_route(
            'admin.roles.index'
        );
    }

    public function edit(Role $role)
    {
        $role->load('permissions');

        return Inertia::render(
            'admin/roles/Edit',
            [
                'role' => $role,
                'permissions' => Permission::where(
                    'guard_name',
                    'web'
                )
                    ->orderBy('name')
                    ->get(),
            ]
        );
    }

    public function update(
        Request $request,
        Role $role
    ) {
        abort_if($role->name === 'SuperAdmin', 403, 'El rol SuperAdmin ya tiene acceso total y no se edita.');

        $validated = $request->validate([
            'name' => [
                'required',
                'string',
                'max:255',
                'unique:roles,name,'.$role->id,
            ],
            'permissions' => [
                'nullable',
                'array',
            ],
            'permissions.*' => [
                'exists:permissions,name',
            ],
        ]);

        $role->update([
            'name' => $validated['name'],
        ]);

        $role->syncPermissions(
            $validated['permissions'] ?? []
        );

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Rol actualizado correctamente.',
        ]);

        return to_route(
            'admin.roles.index'
        );
    }

    public function destroy(Role $role)
    {
        if ($role->name === 'SuperAdmin') {
            Inertia::flash('toast', [
                'type' => 'error',
                'message' => 'El rol SuperAdmin no puede ser eliminado.',
            ]);

            return back();
        }

        $role->delete();

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Rol eliminado correctamente.',
        ]);

        return to_route(
            'admin.roles.index'
        );
    }
}
