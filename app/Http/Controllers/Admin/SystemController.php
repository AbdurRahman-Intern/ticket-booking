<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Models\Agency;
use App\Models\AuditLog;
use App\Models\Inquiry;
use App\Models\Setting;
use App\Models\User;
use App\Services\AgencyService;
use App\Services\AuditLogger;
use App\Support\Ui;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Users, inquiries, partners, website settings, roles and audit logs. */
class SystemController extends Controller
{
    public function users(Request $request): Response
    {
        $query = User::with(['agency:id,name', 'roles'])->orderBy('name');
        Ui::search($query, $request->query('search'), ['name', 'email']);

        return Inertia::render('shared/list', [
            'title' => 'User Management',
            'columns' => [Ui::column('name', 'Name'), Ui::column('email', 'Email'), Ui::column('agency', 'Agency'), Ui::column('role', 'Role'), Ui::column('active', 'Active', 'bool')],
            'rows' => Ui::paginate($query, fn (User $u) => [
                'id' => $u->id,
                'cells' => ['name' => $u->name, 'email' => $u->email, 'agency' => $u->agency?->name ?? 'Platform', 'role' => ucfirst(str_replace('_', ' ', $u->roles->first()?->name ?? '-')), 'active' => $u->is_active],
                'actions' => $u->id === $request->user()->id ? [] : [
                    Ui::action($u->is_active ? 'Deactivate' : 'Activate', "/admin/users/{$u->id}/toggle", confirm: "Change access for {$u->email}?"),
                    Ui::action('Resend invitation', "/admin/users/{$u->id}/invite"),
                ],
            ]),
            'filters' => [Ui::field('search', 'Name or email')],
            'values' => $request->query(),
        ]);
    }

    public function toggleUser(Request $request, User $user): RedirectResponse
    {
        abort_if($user->id === $request->user()->id, 422, 'You cannot deactivate yourself.');
        $user->forceFill(['is_active' => ! $user->is_active])->save();
        AuditLogger::log($user->is_active ? 'user.activated' : 'user.deactivated', $user->email);

        return back();
    }

    public function inviteUser(User $user, AgencyService $agencies): RedirectResponse
    {
        $sent = $agencies->invite($user);
        Inertia::flash('toast', ['type' => $sent ? 'success' : 'error', 'message' => $sent ? 'Invitation sent.' : 'The email could not be sent.']);

        return back();
    }

    public function inquiries(Request $request): Response
    {
        $type = $request->query('type') === 'contact' ? 'contact' : 'partner';

        return Inertia::render('shared/list', [
            'title' => $type === 'partner' ? 'Partner Applications' : 'Contact Messages',
            'description' => 'An application never creates an account by itself.',
            'columns' => [Ui::column('date', 'Received', 'date'), Ui::column('agency', 'Agency'), Ui::column('contact', 'Contact'), Ui::column('reach', 'Email / phone'), Ui::column('city', 'City'), Ui::column('message', 'Message'), Ui::column('status', 'Status', 'status')],
            'rows' => Ui::paginate(Inquiry::where('type', $type)->latest('id'), fn (Inquiry $i) => [
                'id' => $i->id,
                'cells' => ['date' => $i->created_at->toDateString(), 'agency' => $i->agency_name, 'contact' => $i->contact_name, 'reach' => "{$i->email} · {$i->phone}", 'city' => $i->city, 'message' => $i->message, 'status' => $i->status],
                'actions' => $i->status === 'new' ? [Ui::action('Mark handled', "/admin/inquiries/{$i->id}/handled")] : [],
            ]),
        ]);
    }

    public function handled(Inquiry $inquiry): RedirectResponse
    {
        $inquiry->update(['status' => 'handled']);

        return back();
    }

    public function partners(): Response
    {
        return Inertia::render('shared/list', [
            'title' => 'Trusted Partners',
            'description' => 'Choose which agencies appear on the public website. Only logo, name, city, country and website are shown.',
            'columns' => [Ui::column('logo', '', 'image'), Ui::column('name', 'Agency'), Ui::column('city', 'City'), Ui::column('status', 'Status', 'status'), Ui::column('public', 'Visible', 'bool')],
            'rows' => Ui::paginate(Agency::orderBy('name'), fn (Agency $a) => [
                'id' => $a->id,
                'cells' => ['logo' => $a->logo_path, 'name' => $a->name, 'city' => $a->city, 'status' => $a->status, 'public' => $a->show_publicly],
                'actions' => [Ui::action($a->show_publicly ? 'Hide' : 'Show', "/admin/partners/{$a->id}/toggle")],
            ]),
        ]);
    }

    public function togglePartner(Agency $agency): RedirectResponse
    {
        $agency->update(['show_publicly' => ! $agency->show_publicly]);
        AuditLogger::log('partner.visibility_changed', $agency->code, ['visible' => $agency->show_publicly]);

        return back();
    }

    public function settings(): Response
    {
        $values = Setting::allValues();
        $fields = [];

        foreach (array_keys(Setting::DEFAULTS) as $key) {
            $label = ucfirst(str_replace('_', ' ', $key));
            $fields[] = $key === 'public_search_enabled'
                ? Ui::field($key, 'Allow public visitors to search flights', 'checkbox', ['default' => $values[$key] === '1'])
                : Ui::field($key, $label, str_ends_with($key, '_text') ? 'textarea' : 'text', ['default' => $values[$key]]);
        }

        return Inertia::render('shared/detail', [
            'title' => 'Website & System Settings',
            'actions' => [Ui::action('Edit settings', '/admin/settings', 'post', 'default', fields: $fields)],
            'sections' => [['title' => 'Current values', 'items' => array_map(fn ($key) => ['label' => ucfirst(str_replace('_', ' ', $key)), 'value' => $values[$key]], array_keys(Setting::DEFAULTS))]],
        ]);
    }

    public function updateSettings(Request $request): RedirectResponse
    {
        $rules = array_fill_keys(array_keys(Setting::DEFAULTS), ['nullable', 'string', 'max:2000']);
        $rules['public_search_enabled'] = ['boolean'];
        foreach (['facebook_url', 'instagram_url', 'linkedin_url'] as $key) {
            $rules[$key] = ['nullable', 'url:https'];
        }

        foreach ($request->validate($rules) as $key => $value) {
            Setting::updateOrCreate(['key' => $key], ['value' => $key === 'public_search_enabled' ? ($value ? '1' : '0') : (string) $value]);
        }
        AuditLogger::log('settings.updated');

        return back();
    }

    public function roles(): Response
    {
        return Inertia::render('shared/list', [
            'title' => 'Roles and Permissions',
            'description' => 'Reference view. Super Admin can do everything; agency administrators choose what each employee may do.',
            'columns' => [Ui::column('permission', 'Permission'), Ui::column('key', 'Key'), Ui::column('admin', 'Agency admin', 'bool'), Ui::column('employee', 'Can be given to employees', 'bool')],
            'rows' => [
                'data' => array_map(fn (Permission $p) => ['id' => $p->value, 'cells' => ['permission' => $p->label(), 'key' => $p->value, 'admin' => true, 'employee' => in_array($p, Permission::delegable(), true)]], Permission::cases()),
                'current_page' => 1, 'last_page' => 1, 'total' => count(Permission::cases()), 'prev_page_url' => null, 'next_page_url' => null,
            ],
        ]);
    }

    public function audit(Request $request): Response
    {
        $query = AuditLog::with('user:id,name')->latest('id');
        Ui::search($query, $request->query('search'), ['action', 'subject']);

        return Inertia::render('shared/list', [
            'title' => 'Audit Logs',
            'columns' => [Ui::column('date', 'Time'), Ui::column('user', 'User'), Ui::column('action', 'Action'), Ui::column('subject', 'Subject'), Ui::column('ip', 'IP address')],
            'rows' => Ui::paginate($query, fn (AuditLog $a) => ['id' => $a->id, 'cells' => ['date' => $a->created_at->format('Y-m-d H:i:s'), 'user' => $a->user?->name ?? 'System', 'action' => $a->action, 'subject' => $a->subject, 'ip' => $a->ip_address]], 25),
            'filters' => [Ui::field('search', 'Action or subject')],
            'values' => $request->query(),
        ]);
    }
}
