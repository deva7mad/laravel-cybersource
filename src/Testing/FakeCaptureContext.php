<?php

namespace JustGeeky\LaravelCybersource\Testing;

use CyberSource\Model\GenerateCaptureContextRequest;
use CyberSource\Model\GenerateUnifiedCheckoutCaptureContextRequest;
use JustGeeky\LaravelCybersource\CaptureContext;
use JustGeeky\LaravelCybersource\ClientFactory;
use JustGeeky\LaravelCybersource\Support\Model;

/**
 * Capture contexts that answer from Cybersource::fake(). They return an unsigned JWT-shaped
 * string whose payload holds your request, so your views and front-end tests have something
 * realistic to render. It is not accepted by CyberSource's JavaScript.
 */
class FakeCaptureContext extends CaptureContext
{
    public function __construct(private readonly CybersourceFake $fake)
    {
        parent::__construct(new ClientFactory([]));
    }

    public function unifiedCheckout(array|GenerateUnifiedCheckoutCaptureContextRequest $request): string
    {
        return $this->fake->captureContextFor('unifiedCheckout', Model::toArray($request));
    }

    public function microform(array|GenerateCaptureContextRequest $request): string
    {
        return $this->fake->captureContextFor('microform', Model::toArray($request));
    }

    /**
     * Decodes a fake capture context without verifying it.
     *
     * @return array<string, mixed>
     */
    public function parse(string $jwt): array
    {
        $parts = explode('.', $jwt);

        return (array) json_decode((string) base64_decode(strtr($parts[1] ?? '', '-_', '+/')), true);
    }
}
