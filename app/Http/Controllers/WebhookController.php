<?php

namespace App\Http\Controllers;

use App\Models\Supplier;
use App\Models\WebhookEvent;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Receives supplier callbacks. Events are verified and stored only; each real
 * adapter must define how to act on them. Adjust the header and signature format
 * to the supplier's documentation.
 */
class WebhookController extends Controller
{
    public function __invoke(Request $request, string $supplier): JsonResponse
    {
        $record = Supplier::where('code', $supplier)->where('is_active', true)->firstOrFail();
        $secret = $record->credentials['webhook_secret'] ?? null;
        abort_unless($secret, 404);

        $expected = hash_hmac('sha256', $request->getContent(), $secret);
        abort_unless(hash_equals($expected, (string) $request->header('X-Signature')), 401);

        $data = $request->validate(['id' => ['required', 'string', 'max:120']]);
        // firstOrCreate + unique index: a replayed event is stored only once.
        WebhookEvent::firstOrCreate(['supplier_code' => $supplier, 'event_id' => $data['id']], ['payload' => $request->json()->all()]);

        return response()->json(['received' => true]);
    }
}
