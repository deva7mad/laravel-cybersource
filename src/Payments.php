<?php

namespace JustGeeky\LaravelCybersource;

use CyberSource\Api\CaptureApi;
use CyberSource\Api\PaymentsApi;
use CyberSource\Api\RefundApi;
use CyberSource\Api\ReversalApi;
use CyberSource\Api\VoidApi;
use CyberSource\Model\AuthReversalRequest;
use CyberSource\Model\CapturePaymentRequest;
use CyberSource\Model\CreatePaymentRequest;
use CyberSource\Model\RefundCaptureRequest;
use CyberSource\Model\RefundPaymentRequest;
use CyberSource\Model\VoidPaymentRequest;
use JustGeeky\LaravelCybersource\Exceptions\CybersourceException;
use JustGeeky\LaravelCybersource\Support\Model;
use Throwable;

/**
 * Payments endpoints (/pts/v2/...). Request arrays use the field names from the
 * CyberSource REST API reference, e.g. orderInformation.amountDetails.totalAmount.
 * SDK model objects are accepted as well.
 */
class Payments
{
    public function __construct(private readonly ClientFactory $factory)
    {
    }

    /** Authorize only. Capture later with capture(). */
    public function authorize(array|CreatePaymentRequest $request): PaymentResult
    {
        if (is_array($request)) {
            $request['processingInformation']['capture'] ??= false;
        }

        return $this->create($request);
    }

    /** Authorize and capture in one call. */
    public function sale(array|CreatePaymentRequest $request): PaymentResult
    {
        if (is_array($request)) {
            $request['processingInformation']['capture'] = true;
        }

        return $this->create($request);
    }

    /** Send a raw create-payment request (POST /pts/v2/payments). */
    public function create(array|CreatePaymentRequest $request): PaymentResult
    {
        return $this->call(fn () => $this->factory->make(PaymentsApi::class)
            ->createPayment(Model::make($request, CreatePaymentRequest::class)));
    }

    /** Capture a previous authorization. $paymentId is the id returned by authorize(). */
    public function capture(string $paymentId, array|CapturePaymentRequest $request): PaymentResult
    {
        return $this->call(fn () => $this->factory->make(CaptureApi::class)
            ->capturePayment(Model::make($request, CapturePaymentRequest::class), $paymentId));
    }

    /** Refund a capture. $captureId is the id returned by capture() (or by sale()). */
    public function refund(string $captureId, array|RefundCaptureRequest $request): PaymentResult
    {
        return $this->call(fn () => $this->factory->make(RefundApi::class)
            ->refundCapture(Model::make($request, RefundCaptureRequest::class), $captureId));
    }

    /** Refund using the payment id of a sale (authorization with capture=true). */
    public function refundPayment(string $paymentId, array|RefundPaymentRequest $request): PaymentResult
    {
        return $this->call(fn () => $this->factory->make(RefundApi::class)
            ->refundPayment(Model::make($request, RefundPaymentRequest::class), $paymentId));
    }

    /** Release an authorization that was never captured. */
    public function reverse(string $paymentId, array|AuthReversalRequest $request): PaymentResult
    {
        return $this->call(fn () => $this->factory->make(ReversalApi::class)
            ->authReversal($paymentId, Model::make($request, AuthReversalRequest::class)));
    }

    /** Void a payment, capture, refund or credit before it settles. */
    public function void(string $id, array|VoidPaymentRequest $request = []): PaymentResult
    {
        return $this->call(fn () => $this->factory->make(VoidApi::class)
            ->voidPayment(Model::make($request, VoidPaymentRequest::class), $id));
    }

    private function call(callable $send): PaymentResult
    {
        try {
            [$response, $statusCode, $headers] = $send();
        } catch (CybersourceException $e) {
            throw $e;
        } catch (Throwable $e) {
            throw CybersourceException::wrap($e);
        }

        return new PaymentResult($response, (int) $statusCode, (array) $headers);
    }
}
