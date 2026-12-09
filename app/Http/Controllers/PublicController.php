<?php

namespace App\Http\Controllers;

use App\Models\Agency;
use App\Models\Airport;
use App\Models\Inquiry;
use App\Models\Setting;
use App\Services\Notifier;
use App\Support\Ui;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** The public website. Nothing private may ever be sent from here. */
class PublicController extends Controller
{
    public function home(): Response
    {
        return Inertia::render('public/home', [
            'content' => Setting::allValues(),
            // Select ONLY the columns approved for public display.
            'partners' => Agency::where('show_publicly', true)->where('status', 'active')->orderBy('name')
                ->get(['name', 'logo_path', 'city', 'country', 'website']),
        ]);
    }

    public function legal(string $page): Response
    {
        return Inertia::render('public/legal', ['page' => $page, 'content' => Setting::allValues()]);
    }

    public function inquiry(Request $request, Notifier $notifier): RedirectResponse
    {
        $data = $request->validate([
            'type' => ['required', 'in:partner,contact'],
            'agency_name' => ['nullable', 'required_if:type,partner', 'string', 'max:150'],
            'contact_name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:150'],
            'phone' => ['required', 'string', 'max:40'],
            'city' => ['nullable', 'string', 'max:80'],
            'message' => ['required', 'string', 'max:3000'],
            'website' => ['prohibited'], // honeypot: real people never fill this hidden field
        ]);

        Inquiry::create($data);
        $notifier->admins('New website inquiry', "{$data['contact_name']} sent a {$data['type']} request.", "/admin/inquiries?type={$data['type']}");
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Thank you. We will contact you soon.']);

        return back();
    }

    /** Airport autocomplete (reference data only). */
    public function airports(Request $request): JsonResponse
    {
        $term = (string) $request->query('q', '');
        $query = Airport::query()->orderBy('city');
        Ui::search($query, $term, ['iata_code', 'city', 'name', 'country']);

        return response()->json($query->limit(8)->get(['iata_code', 'name', 'city', 'country']));
    }
}
