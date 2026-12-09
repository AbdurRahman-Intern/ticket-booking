<?php

namespace App\Http\Controllers;

use App\Models\Passenger;
use App\Models\Setting;
use App\Services\AuditLogger;
use App\Support\Ui;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Passengers, notifications, agency profile and support. */
class AccountController extends Controller
{
    public function passengers(Request $request): Response
    {
        $query = Passenger::with('agency:id,name')->orderBy('last_name');
        Ui::search($query, $request->query('search'), ['first_name', 'last_name']);
        $canEdit = $request->user()->agency_id && $request->user()->can('passengers.manage');

        return Inertia::render('shared/list', [
            'title' => 'Passengers',
            'description' => 'Passport numbers are encrypted in the database and masked on screen.',
            'actions' => $canEdit ? [Ui::action('Add passenger', '/passengers', 'post', 'default', fields: $this->passengerFields())] : [],
            'columns' => [
                Ui::column('name', 'Name'), Ui::column('agency', 'Agency'), Ui::column('nationality', 'Nationality'),
                Ui::column('passport', 'Passport'), Ui::column('expiry', 'Expires', 'date'),
            ],
            'rows' => Ui::paginate($query, fn (Passenger $p) => [
                'id' => $p->id,
                'cells' => [
                    'name' => "{$p->title} {$p->first_name} {$p->last_name}", 'agency' => $p->agency->name, 'nationality' => $p->nationality,
                    'passport' => $p->maskedPassport(), 'expiry' => $p->passport_expiry?->toDateString(),
                ],
                // The passport field starts empty so the full number is never sent to the browser.
                'actions' => $canEdit ? [Ui::action('Edit', "/passengers/{$p->id}", fields: $this->passengerFields($p))] : [],
            ]),
            'filters' => [Ui::field('search', 'Name')],
            'values' => $request->query(),
        ]);
    }

    public function savePassenger(Request $request, ?Passenger $passenger = null): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'in:Mr,Mrs,Ms,Mstr,Miss'],
            'first_name' => ['required', 'string', 'max:60'],
            'last_name' => ['required', 'string', 'max:60'],
            'date_of_birth' => ['required', 'date', 'before_or_equal:today'],
            'nationality' => ['nullable', 'string', 'max:60'],
            'passport_number' => ['nullable', 'alpha_num', 'between:5,20'],
            'passport_expiry' => ['nullable', 'date'],
            'phone' => ['nullable', 'string', 'max:40'],
        ]);

        if (empty($data['passport_number'])) {
            unset($data['passport_number']); // blank means "keep the stored number"
        }

        $passenger?->exists
            ? $passenger->update($data)
            : Passenger::create([...$data, 'agency_id' => $request->user()->agency_id]);
        AuditLogger::log('passenger.saved', $data['last_name']);

        return back();
    }

    private function passengerFields(?Passenger $p = null): array
    {
        return [
            Ui::field('title', 'Title', 'select', ['required' => true, 'default' => $p?->title ?? 'Mr', 'options' => Ui::options(['Mr' => 'Mr', 'Mrs' => 'Mrs', 'Ms' => 'Ms', 'Mstr' => 'Mstr', 'Miss' => 'Miss'])]),
            Ui::field('first_name', 'First name', 'text', ['required' => true, 'default' => $p?->first_name]),
            Ui::field('last_name', 'Last name', 'text', ['required' => true, 'default' => $p?->last_name]),
            Ui::field('date_of_birth', 'Date of birth', 'date', ['required' => true, 'default' => $p?->date_of_birth?->toDateString()]),
            Ui::field('nationality', 'Nationality', 'text', ['default' => $p?->nationality]),
            Ui::field('passport_number', 'Passport number', 'text', ['help' => $p?->passport_number ? 'Leave blank to keep the stored number.' : null]),
            Ui::field('passport_expiry', 'Passport expiry', 'date', ['default' => $p?->passport_expiry?->toDateString()]),
            Ui::field('phone', 'Phone', 'text', ['default' => $p?->phone]),
        ];
    }

    public function notifications(Request $request): Response
    {
        return Inertia::render('shared/list', [
            'title' => 'Notifications',
            'actions' => [Ui::action('Mark all as read', '/notifications/read')],
            'columns' => [Ui::column('title', 'Title'), Ui::column('message', 'Message'), Ui::column('date', 'Received'), Ui::column('read', 'Read', 'bool')],
            'rows' => Ui::paginate($request->user()->notifications(), fn ($n) => [
                'id' => $n->id,
                'href' => $n->data['path'],
                'cells' => ['title' => $n->data['title'], 'message' => $n->data['message'], 'date' => $n->created_at->format('Y-m-d H:i'), 'read' => $n->read_at !== null],
            ]),
        ]);
    }

    public function readNotifications(Request $request): RedirectResponse
    {
        $request->user()->unreadNotifications->markAsRead();

        return back();
    }

    public function profile(Request $request): Response
    {
        $agency = $request->user()->agency;
        $fields = array_map(
            fn ($name, $label) => Ui::field($name, $label, 'text', ['default' => $agency->{$name}, 'required' => ! in_array($name, ['address', 'website'], true)]),
            ['contact_name', 'email', 'phone', 'city', 'address', 'website'],
            ['Contact person', 'Email', 'Phone', 'City', 'Address', 'Website'],
        );

        return Inertia::render('shared/detail', [
            'title' => 'Agency Profile',
            'status' => $agency->status,
            'actions' => [Ui::action('Edit profile', '/agency-profile', 'post', 'default', fields: $fields)],
            'sections' => [['title' => $agency->name, 'items' => [
                ['label' => 'Agency reference', 'value' => $agency->code],
                ['label' => 'Contact person', 'value' => $agency->contact_name],
                ['label' => 'Email', 'value' => $agency->email],
                ['label' => 'Phone', 'value' => $agency->phone],
                ['label' => 'City', 'value' => "{$agency->city}, {$agency->country}"],
                ['label' => 'Address', 'value' => $agency->address],
                ['label' => 'Website', 'value' => $agency->website],
            ]]],
        ]);
    }

    public function updateProfile(Request $request): RedirectResponse
    {
        // Name, licence, status and fees are controlled by the platform owner only.
        $request->user()->agency->update($request->validate([
            'contact_name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email'],
            'phone' => ['required', 'string', 'max:40'],
            'city' => ['required', 'string', 'max:80'],
            'address' => ['nullable', 'string', 'max:255'],
            'website' => ['nullable', 'url:http,https'],
        ]));
        AuditLogger::log('agency.profile_updated', $request->user()->agency->code);

        return back();
    }

    public function support(Request $request): Response
    {
        $content = Setting::allValues();
        $user = $request->user();

        return Inertia::render('shared/detail', [
            'title' => 'Support',
            'actions' => [Ui::action('Send a message', '/inquiries', 'post', 'default', fields: [
                Ui::field('type', '', 'hidden', ['default' => 'contact']),
                Ui::field('contact_name', 'Your name', 'text', ['required' => true, 'default' => $user->name]),
                Ui::field('email', 'Email', 'email', ['required' => true, 'default' => $user->email]),
                Ui::field('phone', 'Phone', 'text', ['required' => true, 'default' => $user->agency?->phone]),
                Ui::field('message', 'How can we help?', 'textarea', ['required' => true]),
            ])],
            'sections' => [['title' => 'Contact AET Tickets', 'items' => [
                ['label' => 'Email', 'value' => $content['contact_email']],
                ['label' => 'Phone', 'value' => $content['contact_phone']],
                ['label' => 'Office', 'value' => $content['contact_address']],
            ]]],
        ]);
    }
}
