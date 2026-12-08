<?php

namespace JustGeeky\LaravelCybersource\SecureAcceptance;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Rejects requests whose Secure Acceptance signature does not match, or (when
 * secure_acceptance.max_reply_age is set) whose signed_date_time is too old.
 * Attach to your receipt / cancel / notification routes:
 *
 *   Route::post('/payments/cybersource/receipt', ReceiptController::class)
 *       ->middleware(VerifySignature::class)
 *       ->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class);
 */
class VerifySignature
{
    public function __construct(private readonly SecureAcceptance $secureAcceptance)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->secureAcceptance->verify($request->post())) {
            abort(403, 'Invalid CyberSource signature.');
        }

        if (! $this->secureAcceptance->isFresh($request->post())) {
            abort(403, 'Expired CyberSource reply.');
        }

        return $next($request);
    }
}
