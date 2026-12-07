<?php

namespace JustGeeky\LaravelCybersource;

use CyberSource\Api\MicroformIntegrationApi;
use CyberSource\Api\UnifiedCheckoutCaptureContextApi;
use CyberSource\Model\GenerateCaptureContextRequest;
use CyberSource\Model\GenerateUnifiedCheckoutCaptureContextRequest;
use CyberSource\Utilities\CaptureContext\CaptureContextParser;
use JustGeeky\LaravelCybersource\Exceptions\CybersourceException;
use JustGeeky\LaravelCybersource\Support\Model;
use Throwable;

/**
 * Capture contexts let the browser collect card data directly with CyberSource
 * (Unified Checkout or Microform), so card numbers never touch your server.
 * The browser returns a transient token, which you pass to Payments as
 * tokenInformation.transientTokenJwt.
 */
class CaptureContext
{
    public function __construct(private readonly ClientFactory $factory)
    {
    }

    /**
     * Unified Checkout capture context (JWT string to hand to the front end).
     */
    public function unifiedCheckout(array|GenerateUnifiedCheckoutCaptureContextRequest $request): string
    {
        return $this->call(fn () => $this->factory->make(UnifiedCheckoutCaptureContextApi::class)
            ->generateUnifiedCheckoutCaptureContext(Model::make($request, GenerateUnifiedCheckoutCaptureContextRequest::class)));
    }

    /**
     * Microform Integration capture context (JWT string to hand to the front end).
     */
    public function microform(array|GenerateCaptureContextRequest $request): string
    {
        return $this->call(fn () => $this->factory->make(MicroformIntegrationApi::class)
            ->generateCaptureContext(Model::make($request, GenerateCaptureContextRequest::class)));
    }

    /**
     * Verify a capture context JWT against CyberSource's public key and return its payload.
     */
    public function parse(string $jwt): array
    {
        try {
            return (array) CaptureContextParser::parseCaptureContextResponse($jwt, $this->factory->merchantConfiguration());
        } catch (Throwable $e) {
            throw CybersourceException::wrap($e);
        }
    }

    private function call(callable $send): string
    {
        try {
            [$response] = $send();
        } catch (CybersourceException $e) {
            throw $e;
        } catch (Throwable $e) {
            throw CybersourceException::wrap($e);
        }

        return trim((string) $response, "\" \n\r\t");
    }
}
