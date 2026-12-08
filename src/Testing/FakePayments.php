<?php

namespace JustGeeky\LaravelCybersource\Testing;

use CyberSource\Model\AuthReversalRequest;
use CyberSource\Model\CapturePaymentRequest;
use CyberSource\Model\CreatePaymentRequest;
use CyberSource\Model\RefundCaptureRequest;
use CyberSource\Model\RefundPaymentRequest;
use CyberSource\Model\VoidPaymentRequest;
use JustGeeky\LaravelCybersource\ClientFactory;
use JustGeeky\LaravelCybersource\PaymentResult;
use JustGeeky\LaravelCybersource\Payments;
use JustGeeky\LaravelCybersource\Support\Model;

/**
 * Payments that answer from Cybersource::fake() instead of calling CyberSource.
 */
class FakePayments extends Payments
{
    public function __construct(private readonly CybersourceFake $fake)
    {
        parent::__construct(new ClientFactory([]));
    }

    public function authorize(array|CreatePaymentRequest $request): PaymentResult
    {
        $request = Model::toArray($request);
        $request['processingInformation']['capture'] ??= false;

        return $this->fake->respond('authorize', $request);
    }

    public function sale(array|CreatePaymentRequest $request): PaymentResult
    {
        $request = Model::toArray($request);
        $request['processingInformation']['capture'] = true;

        return $this->fake->respond('sale', $request);
    }

    public function create(array|CreatePaymentRequest $request): PaymentResult
    {
        return $this->fake->respond('create', Model::toArray($request));
    }

    public function capture(string $paymentId, array|CapturePaymentRequest $request): PaymentResult
    {
        return $this->fake->respond('capture', Model::toArray($request), $paymentId);
    }

    public function refund(string $captureId, array|RefundCaptureRequest $request): PaymentResult
    {
        return $this->fake->respond('refund', Model::toArray($request), $captureId);
    }

    public function refundPayment(string $paymentId, array|RefundPaymentRequest $request): PaymentResult
    {
        return $this->fake->respond('refundPayment', Model::toArray($request), $paymentId);
    }

    public function reverse(string $paymentId, array|AuthReversalRequest $request): PaymentResult
    {
        return $this->fake->respond('reverse', Model::toArray($request), $paymentId);
    }

    public function void(string $id, array|VoidPaymentRequest $request = []): PaymentResult
    {
        return $this->fake->respond('void', Model::toArray($request), $id);
    }
}
