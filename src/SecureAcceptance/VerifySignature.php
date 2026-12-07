<?php

namespace JustGeeky\LaravelCybersource\SecureAcceptance;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Rejects requests whose Secure Acceptance signature does not match.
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

        return $next($request);
    }
}
