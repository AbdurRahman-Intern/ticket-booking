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
 */
abstract class AbstractHttpProvider implements FlightProviderInterface
{
    public function __construct(protected Supplier $supplier) {}

    public function code(): string
    {
        return $this->supplier->code;
    }

    public function name(): string
    {
        return $this->supplier->name;
    }

    public function supports(string $capability): bool
    {
        return in_array($capability, $this->capabilities(), true);
    }

    /** Add the supplier's own authentication (OAuth token, API key header...). */
    abstract protected function authenticate(PendingRequest $request): PendingRequest;

    /**
     * Send one request.
     *
     * $safeToRetry must be TRUE ONLY for read operations (search, status).
     * Never retry reserve / ticket: the first attempt may have succeeded.
     *
     * @param  array<string, mixed>  $payload
     */
    protected function send(string $operation, string $method, string $path, array $payload = [], bool $safeToRetry = false): Response
    {
        if (! RateLimiter::attempt("supplier:{$this->code()}", 60, fn () => true)) {
            throw new RuntimeException('Supplier rate limit reached.');
        }

        $request = $this->authenticate(Http::baseUrl((string) $this->supplier->base_url)->acceptJson()->connectTimeout(5)->timeout(20));

        if ($safeToRetry) {
            $request = $request->retry(2, 300, throw: false);
        }

        $started = microtime(true);

        try {
            $response = $request->send($method, $path, $payload === [] ? [] : ['json' => $payload]);
        } catch (ConnectionException $exception) {
            $this->record($operation, null, $started);
            throw $exception;
        }

        $this->record($operation, $response->status(), $started);

        return $response;
    }

    /** Only metadata is logged: no headers, bodies, credentials or passenger data. */
    private function record(string $operation, ?int $status, float $started): void
    {
        $duration = (int) ((microtime(true) - $started) * 1000);
        $ok = $status !== null && $status < 400;

        ApiLog::create(['supplier_code' => $this->code(), 'operation' => $operation, 'status_code' => $status, 'duration_ms' => $duration, 'successful' => $ok]);
        $this->supplier->recordCall($ok, $duration);
    }
}
