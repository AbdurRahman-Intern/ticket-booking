<?php

namespace App\Integrations\FlightProviders;

use App\Contracts\FlightProviderInterface;
use App\Models\ApiLog;
use App\Models\Supplier;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use RuntimeException;

/**
 * Base class for REAL supplier adapters (none exist yet, because no commercial
 * agreement or API documentation is available).
 *
 * It provides timeouts, rate limiting, health statistics and safe logging.
 * See app/Integrations/FlightProviders/README.md before adding an adapter.
 *
 * How it fits in the platform: a real adapter (for example DuffelProvider) extends this
 * class and only has to say how to log in to the supplier (authenticate()) and how to
 * translate data. All the risky, shared work (timeouts, rate limit, logging) lives here,
 * so every supplier behaves the same way.
 */
abstract class AbstractHttpProvider implements FlightProviderInterface
{
    /**
     * Keep the Supplier database record (base URL, credentials, code, name) on the adapter.
     *
     * @param  Supplier  $supplier  the row from the suppliers table that this adapter talks to
     */
    public function __construct(protected Supplier $supplier) {}

    /**
     * Short unique code of the supplier (for example "duffel"), taken from the database record.
     *
     * @return string the supplier code
     */
    public function code(): string
    {
        return $this->supplier->code;
    }

    /**
     * Human-readable supplier name shown in screens, taken from the database record.
     *
     * @return string the supplier name
     */
    public function name(): string
    {
        return $this->supplier->name;
    }

    /**
     * Tell the caller whether this supplier can do a given operation (search, reserve, ticket...).
     *
     * @param  string  $capability  the operation name to check
     * @return bool true when the adapter lists it in capabilities()
     */
    public function supports(string $capability): bool
    {
        // Strict comparison (true) so "0" or other loosely-equal values never match by accident.
        return in_array($capability, $this->capabilities(), true);
    }

    /**
     * Add the supplier's own authentication (OAuth token, API key header...).
     * Each real adapter must implement this, because every supplier logs in differently.
     *
     * @param  PendingRequest  $request  the HTTP request being prepared
     * @return PendingRequest the same request with the credentials attached
     */
    abstract protected function authenticate(PendingRequest $request): PendingRequest;

    /**
     * Send one request.
     *
     * $safeToRetry must be TRUE ONLY for read operations (search, status).
     * Never retry reserve / ticket: the first attempt may have succeeded.
     *
     * @param  string  $operation  a label for our logs (for example "search")
     * @param  string  $method  HTTP method such as GET or POST
     * @param  string  $path  path added after the supplier's base URL
     * @param  array<string, mixed>  $payload  data sent as a JSON body (empty means no body)
     * @param  bool  $safeToRetry  true only for harmless read calls
     * @return Response the supplier's HTTP response
     */
    protected function send(string $operation, string $method, string $path, array $payload = [], bool $safeToRetry = false): Response
    {
        // Rate limiting: allow at most 60 calls per minute per supplier so we never flood
        // (or get banned by) the supplier. attempt() returns false once the limit is used up.
        if (! RateLimiter::attempt("supplier:{$this->code()}", 60, fn () => true)) {
            throw new RuntimeException('Supplier rate limit reached.');
        }

        // Build the request: base URL from the database, JSON answers, give up connecting after
        // 5 seconds and the whole call after 20 seconds, then let the adapter add its credentials.
        $request = $this->authenticate(Http::baseUrl((string) $this->supplier->base_url)->acceptJson()->connectTimeout(5)->timeout(20));

        // Retries: only reads may be repeated (2 retries, 300 ms apart). A booking or ticketing
        // call must NEVER be retried: if the first try reached the supplier but the answer got
        // lost, a second try could book or charge twice. throw: false means a failed retry
        // gives back the response instead of raising an exception.
        if ($safeToRetry) {
            $request = $request->retry(2, 300, throw: false);
        }

        // Remember the start time so we can log how long the call took.
        $started = microtime(true);

        try {
            // Only attach a JSON body when there is something to send.
            $response = $request->send($method, $path, $payload === [] ? [] : ['json' => $payload]);
        } catch (ConnectionException $exception) {
            // Network failure: we got no status code, so log it as null, then let the caller decide.
            $this->record($operation, null, $started);
            throw $exception;
        }

        $this->record($operation, $response->status(), $started);

        return $response;
    }

    /**
     * Store one log row and update the supplier's health statistics.
     * Only metadata is logged: no headers, bodies, credentials or passenger data.
     *
     * @param  string  $operation  label of the call
     * @param  int|null  $status  HTTP status code, or null when there was no response
     * @param  float  $started  time the call started (from microtime)
     */
    private function record(string $operation, ?int $status, float $started): void
    {
        // Convert the elapsed seconds into whole milliseconds.
        $duration = (int) ((microtime(true) - $started) * 1000);
        // A call is "successful" only if we got a response and it was not an error (below 400).
        $ok = $status !== null && $status < 400;

        ApiLog::create(['supplier_code' => $this->code(), 'operation' => $operation, 'status_code' => $status, 'duration_ms' => $duration, 'successful' => $ok]);
        // Feeds the supplier health numbers shown in the admin area.
        $this->supplier->recordCall($ok, $duration);
    }
}
