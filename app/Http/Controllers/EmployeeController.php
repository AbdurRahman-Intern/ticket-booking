<?php

namespace App\Http\Controllers;

use App\Enums\Permission;
use App\Enums\Role;
use App\Models\User;
use App\Services\AgencyService;
use App\Services\AuditLogger;
use App\Support\Ui;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** An agency administrator manages employees of THEIR OWN agency only. */
class EmployeeController extends Controller
{
    public function index(Request $request): Response
    {
        // User has no global agency scope, so always filter explicitly here.
        $query = User::where('agency_id', $request->user()->agency_id)->with(['roles', 'permissions'])->orderBy('name');

        return Inertia::render('shared/list', [
            'title' => 'Employees',
            'description' => 'Employees share the agency wallet and can only do what you allow.',
            'actions' => [Ui::action('Add employee', '/employees', 'post', 'default', fields: [
                Ui::field('name', 'Full name', 'text', ['required' => true]),
                Ui::field('email', 'Email', 'email', ['required' => true]),
                $this->permissionField(['flights.search', 'bookings.view', 'bookings.create']),
            ])],
            'columns' => [Ui::column('name', 'Name'), Ui::column('email', 'Email'), Ui::column('role', 'Role'), Ui::column('active', 'Active', 'bool')],
            'rows' => Ui::paginate($query, function (User $u) {
                $employee = $u->hasRole(Role::AgencyEmployee->value);

                return [
                    'id' => $u->id,
                    'cells' => ['name' => $u->name, 'email' => $u->email, 'role' => $employee ? 'Employee' : 'Administrator', 'active' => $u->is_active],
                    'actions' => $employee ? [
                        Ui::action('Permissions', "/employees/{$u->id}/permissions", fields: [$this->permissionField($u->permissions->pluck('name')->all())]),
                        Ui::action($u->is_active ? 'Deactivate' : 'Activate', "/employees/{$u->id}/toggle", confirm: 'Change access for this employee?'),
                    ] : [],
                ];
            }),
        ]);
    }

    public function store(Request $request, AgencyService $agencies): RedirectResponse
    {
        // Emails are saved in lower case, so check uniqueness the same way.
        $request->merge(['email' => strtolower((string) $request->input('email'))]);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:150', 'unique:users,email'],
            ...$this->permissionRules(),
        ]);

        $user = $agencies->createUser($data['name'], $data['email'], $request->user()->agency_id, Role::AgencyEmployee);
        $user->syncPermissions($data['permissions'] ?? []);
        $sent = $agencies->invite($user);
        AuditLogger::log('employee.created', $user->email, ['permissions' => $data['permissions'] ?? []]);
        Inertia::flash('toast', ['type' => 'success', 'message' => $sent ? 'Employee invited.' : 'Employee created, but the email could not be sent.']);

        return back();
    }

    public function permissions(Request $request, int $employee): RedirectResponse
    {
        $user = $this->find($request, $employee);
        $data = $request->validate($this->permissionRules());
        $user->syncPermissions($data['permissions'] ?? []);
        AuditLogger::log('employee.permissions_changed', $user->email, $data);

        return back();
    }

    public function toggle(Request $request, int $employee): RedirectResponse
    {
        $user = $this->find($request, $employee);
        $user->forceFill(['is_active' => ! $user->is_active])->save();
        AuditLogger::log($user->is_active ? 'employee.activated' : 'employee.deactivated', $user->email);

        return back();
    }

    /** 404 for anyone outside this agency or for another administrator. */
    private function find(Request $request, int $id): User
    {
        return User::where('agency_id', $request->user()->agency_id)->role(Role::AgencyEmployee->value)->findOrFail($id);
    }

    private function permissionRules(): array
    {
        return [
            'permissions' => ['array'],
            // Only delegable permissions are accepted, whatever the browser sends.
            'permissions.*' => ['in:'.implode(',', array_map(fn ($p) => $p->value, Permission::delegable()))],
        ];
    }

    private function permissionField(array $selected): array
    {
        return Ui::field('permissions', 'Permissions', 'checkboxes', [
            'default' => $selected,
            'options' => array_map(fn (Permission $p) => ['value' => $p->value, 'label' => $p->label()], Permission::delegable()),
        ]);
    }
}
