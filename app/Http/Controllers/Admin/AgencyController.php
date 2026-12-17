<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\Agency;
use App\Models\User;
use App\Services\AgencyService;
use App\Services\AuditLogger;
use App\Support\Ui;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Agencies are never deleted: they are suspended, so financial history stays intact. */
class AgencyController extends Controller
{
    public function index(Request $request): Response
    {
        $query = Agency::with('wallet')->orderBy('name')->when($request->query('status'), fn ($q, $v) => $q->where('status', $v));
        Ui::search($query, $request->query('search'), ['name', 'code', 'city']);

        return Inertia::render('shared/list', [
            'title' => 'Travel Agencies',
            'actions' => [Ui::action('Register agency', '/admin/agencies', 'post', 'default', fields: [
                ...$this->fields(),
                Ui::field('currency', 'Wallet currency', 'select', ['required' => true, 'default' => 'USD', 'options' => Ui::options(['USD' => 'USD', 'AFN' => 'AFN', 'AUD' => 'AUD'])]),
                Ui::field('service_fee', 'Booking service fee (optional)', 'text', ['help' => 'Leave blank to use the global fee rules.']),
                Ui::field('admin_name', 'Administrator name', 'text', ['required' => true]),
                Ui::field('admin_email', 'Administrator email', 'email', ['required' => true]),
            ])],
            'columns' => [
                Ui::column('logo', '', 'image'), Ui::column('name', 'Agency'), Ui::column('code', 'Reference'), Ui::column('city', 'City'),
                Ui::column('balance', 'Available', 'money'), Ui::column('public', 'Public partner', 'bool'), Ui::column('status', 'Status', 'status'),
            ],
            'rows' => Ui::paginate($query, fn (Agency $a) => [
                'id' => $a->id,
                'href' => "/admin/agencies/{$a->id}",
                'cells' => [
                    'logo' => $a->logo_path, 'name' => $a->name, 'code' => $a->code, 'city' => "{$a->city}, {$a->country}",
                    'balance' => Ui::money($a->wallet->available_minor, $a->wallet->currency), 'public' => $a->show_publicly, 'status' => $a->status,
                ],
            ]),
            'filters' => [Ui::field('search', 'Name, reference or city'), Ui::field('status', 'Status', 'select', ['options' => Ui::choices('active', 'suspended')])],
            'values' => $request->query(),
        ]);
    }

    public function store(Request $request, AgencyService $agencies): RedirectResponse
    {
        // Emails are saved in lower case, so check uniqueness the same way.
        $request->merge(['admin_email' => strtolower((string) $request->input('admin_email'))]);

        $data = $request->validate([
            ...$this->rules(),
            'currency' => ['required', 'in:USD,AFN,AUD'],
            'service_fee' => ['nullable', 'regex:/^\d{1,6}(\.\d{1,2})?$/'],
            'admin_name' => ['required', 'string', 'max:100'],
            'admin_email' => ['required', 'email', 'unique:users,email'],
        ]);

        $agency = $agencies->register($this->withLogo($request, $data));
        Inertia::flash('toast', ['type' => 'success', 'message' => "{$agency->name} registered and invitation sent."]);

        return to_route('admin.agencies.show', $agency);
    }

    public function show(Agency $agency): Response
    {
        $wallet = $agency->wallet;
        $ticketed = $agency->bookings()->where('status', 'ticketed');
        $active = $agency->isActive();

        return Inertia::render('shared/detail', [
            'title' => $agency->name,
            'status' => $agency->status,
            'actions' => [
                Ui::action('Edit', "/admin/agencies/{$agency->id}", 'post', 'outline', fields: $this->fields($agency)),
                Ui::link('Wallet history', "/reports?type=transactions&agency={$agency->id}&currency={$wallet->currency}"),
                Ui::action($active ? 'Suspend' : 'Reactivate', "/admin/agencies/{$agency->id}/status", 'post', $active ? 'destructive' : 'default',
                    $active ? 'Suspend this agency? Its users are signed out and cannot book.' : 'Reactivate this agency?'),
            ],
            'sections' => [
                ['title' => 'Profile', 'items' => [
                    ['label' => 'Reference', 'value' => $agency->code], ['label' => 'Contact person', 'value' => $agency->contact_name],
                    ['label' => 'Email', 'value' => $agency->email], ['label' => 'Phone', 'value' => $agency->phone],
                    ['label' => 'Location', 'value' => "{$agency->city}, {$agency->country}"], ['label' => 'Address', 'value' => $agency->address],
                    ['label' => 'License', 'value' => $agency->license_number], ['label' => 'Shown on website', 'value' => $agency->show_publicly ? 'Yes' : 'No'],
                ]],
                ['title' => 'Wallet and performance', 'items' => [
                    ['label' => 'Available', 'value' => Ui::money($wallet->available_minor, $wallet->currency), 'type' => 'money'],
                    ['label' => 'Reserved', 'value' => Ui::money($wallet->reserved_minor, $wallet->currency), 'type' => 'money'],
                    ['label' => 'Ticketed bookings', 'value' => (clone $ticketed)->count()],
                    ['label' => 'Ticket sales', 'value' => Ui::money((int) (clone $ticketed)->sum('total_minor'), $wallet->currency), 'type' => 'money'],
                    ['label' => 'Service fees earned', 'value' => Ui::money((int) $ticketed->sum('service_fee_minor'), $wallet->currency), 'type' => 'money'],
                ]],
            ],
            'tables' => [[
                'title' => 'Users',
                'columns' => [Ui::column('name', 'Name'), Ui::column('email', 'Email'), Ui::column('role', 'Role'), Ui::column('active', 'Active', 'bool')],
                'rows' => $agency->users()->with('roles')->get()->map(fn (User $u) => ['id' => $u->id, 'cells' => [
                    'name' => $u->name, 'email' => $u->email, 'active' => $u->is_active,
                    'role' => $u->hasRole(Role::AgencyAdmin->value) ? 'Administrator' : 'Employee',
                ]]),
            ]],
        ]);
    }

    public function update(Request $request, Agency $agency): RedirectResponse
    {
        $data = $this->withLogo($request, $request->validate($this->rules()));
        $agency->update($data);
        AuditLogger::log('agency.updated', $agency->code, agencyId: $agency->id);

        return back();
    }

    public function status(Agency $agency): RedirectResponse
    {
        $agency->update(['status' => $agency->isActive() ? 'suspended' : 'active']);
        AuditLogger::log("agency.{$agency->status}", $agency->code, agencyId: $agency->id);

        return back();
    }

    private function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'contact_name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email'],
            'phone' => ['required', 'string', 'max:40'],
            'country' => ['required', 'string', 'max:80'],
            'city' => ['required', 'string', 'max:80'],
            'address' => ['nullable', 'string', 'max:255'],
            'license_number' => ['nullable', 'string', 'max:80'],
            'website' => ['nullable', 'url:http,https'],
            'show_publicly' => ['boolean'],
            // SVG is excluded on purpose: it can contain scripts.
            'logo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:1024'],
        ];
    }

    private function withLogo(Request $request, array $data): array
    {
        unset($data['logo']);

        if ($request->hasFile('logo')) {
            $data['logo_path'] = $request->file('logo')->store('logos', 'public');
        }

        return $data;
    }

    private function fields(?Agency $a = null): array
    {
        $text = fn (string $name, string $label, bool $required = true) => Ui::field($name, $label, 'text', ['required' => $required, 'default' => $a?->{$name}]);

        return [
            $text('name', 'Agency name'), $text('contact_name', 'Owner or contact person'), $text('email', 'Email'), $text('phone', 'Phone'),
            Ui::field('country', 'Country', 'text', ['required' => true, 'default' => $a?->country ?? 'Afghanistan']),
            $text('city', 'Province or city'), $text('address', 'Address', false), $text('license_number', 'Business license number', false),
            $text('website', 'Website', false),
            Ui::field('logo', 'Logo (PNG, JPG, WebP)', 'file'),
            Ui::field('show_publicly', 'Show as trusted partner on the public website', 'checkbox', ['default' => $a?->show_publicly ?? false]),
        ];
    }
}
