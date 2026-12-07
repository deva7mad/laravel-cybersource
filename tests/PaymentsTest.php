<?php

namespace JustGeeky\LaravelCybersource\Tests;

use CyberSource\Api\CaptureApi;
use CyberSource\Api\PaymentsApi;
use CyberSource\Api\RefundApi;
use CyberSource\Api\ReversalApi;
use CyberSource\Api\VoidApi;
use CyberSource\ApiException;
use CyberSource\Model\AuthReversalRequest;
use CyberSource\Model\CapturePaymentRequest;
use CyberSource\Model\CreatePaymentRequest;
use CyberSource\Model\PtsV2PaymentsPost201Response;
use CyberSource\Model\RefundCaptureRequest;
use CyberSource\Model\VoidPaymentRequest;
use JustGeeky\LaravelCybersource\ClientFactory;
use JustGeeky\LaravelCybersource\Exceptions\ApiRequestException;
use JustGeeky\LaravelCybersource\Payments;
use JustGeeky\LaravelCybersource\Support\Model;
use Mockery;
use PHPUnit\Framework\Attributes\Test;

class PaymentsTest extends TestCase
{
    private function payments(string $apiClass, object $api): Payments
    {
        $factory = Mockery::mock(ClientFactory::class);
        $factory->shouldReceive('make')->with($apiClass)->andReturn($api);

        return new Payments($factory);
    }

    private function order(): array
    {
        return [
            'clientReferenceInformation' => ['code' => 'ORDER-1001'],
            'tokenInformation' => ['transientTokenJwt' => 'eyJ.transient.token'],
            'orderInformation' => [
                'amountDetails' => ['totalAmount' => '49.99', 'currency' => 'USD'],
                'billTo' => ['firstName' => 'Jane', 'lastName' => 'Doe', 'email' => 'jane@example.com'],
            ],
        ];
    }

    private function response(array $data): PtsV2PaymentsPost201Response
    {
        return Model::make($data, PtsV2PaymentsPost201Response::class);
    }

    #[Test]
    public function sale_sends_a_captured_payment_built_from_the_array(): void
    {
        $api = Mockery::mock(PaymentsApi::class);
        $api->shouldReceive('createPayment')->once()
            ->with(Mockery::on(function (CreatePaymentRequest $request) {
                return $request->getProcessingInformation()->getCapture() === true
                    && $request->getOrderInformation()->getAmountDetails()->getTotalAmount() === '49.99'
                    && $request->getTokenInformation()->getTransientTokenJwt() === 'eyJ.transient.token'
                    && $request->getClientReferenceInformation()->getCode() === 'ORDER-1001';
            }))
            ->andReturn([$this->response([
                'id' => '7000000000000000000000',
                'status' => 'AUTHORIZED',
                'clientReferenceInformation' => ['code' => 'ORDER-1001'],
                'processorInformation' => ['approvalCode' => '831000'],
            ]), 201, ['v-c-correlation-id' => 'abc']]);

        $result = $this->payments(PaymentsApi::class, $api)->sale($this->order());

        $this->assertTrue($result->successful());
        $this->assertFalse($result->declined());
        $this->assertSame('7000000000000000000000', $result->id());
        $this->assertSame('ORDER-1001', $result->reference());
        $this->assertSame('831000', $result->get('processorInformation.approvalCode'));
        $this->assertSame(201, $result->statusCode());
        $this->assertSame(['v-c-correlation-id' => 'abc'], $result->headers());
    }

    #[Test]
    public function authorize_does_not_capture_by_default(): void
    {
        $api = Mockery::mock(PaymentsApi::class);
        $api->shouldReceive('createPayment')->once()
            ->with(Mockery::on(fn (CreatePaymentRequest $r) => $r->getProcessingInformation()->getCapture() === false))
            ->andReturn([$this->response(['id' => '1', 'status' => 'AUTHORIZED']), 201, []]);

        $this->assertTrue($this->payments(PaymentsApi::class, $api)->authorize($this->order())->successful());
    }

    #[Test]
    public function declines_come_back_as_results_not_exceptions(): void
    {
        $api = Mockery::mock(PaymentsApi::class);
        $api->shouldReceive('createPayment')->andReturn([$this->response([
            'id' => '1',
            'status' => 'DECLINED',
            'errorInformation' => ['reason' => 'INSUFFICIENT_FUND', 'message' => 'Decline - Insufficient funds in the account.'],
        ]), 201, []]);

        $result = $this->payments(PaymentsApi::class, $api)->sale($this->order());

        $this->assertTrue($result->declined());
        $this->assertSame('INSUFFICIENT_FUND', $result->reason());
        $this->assertSame('Decline - Insufficient funds in the account.', $result->message());
    }

    #[Test]
    public function review_statuses_are_neither_successful_nor_declined(): void
    {
        $api = Mockery::mock(PaymentsApi::class);
        $api->shouldReceive('createPayment')->andReturn([$this->response(['id' => '1', 'status' => 'AUTHORIZED_PENDING_REVIEW']), 201, []]);

        $result = $this->payments(PaymentsApi::class, $api)->sale($this->order());

        $this->assertTrue($result->requiresReview());
        $this->assertFalse($result->successful());
        $this->assertFalse($result->declined());
    }

    #[Test]
    public function api_errors_are_wrapped(): void
    {
        $api = Mockery::mock(PaymentsApi::class);
        $api->shouldReceive('createPayment')->andThrow(new ApiException('[400] Error', 400, [], json_decode(json_encode([
            'status' => 'INVALID_REQUEST',
            'reason' => 'MISSING_FIELD',
            'message' => 'Declined - The request is missing one or more fields',
            'details' => [['field' => 'orderInformation.billTo.country', 'reason' => 'MISSING_FIELD']],
        ]))));

        try {
            $this->payments(PaymentsApi::class, $api)->sale($this->order());
            $this->fail('Expected ApiRequestException');
        } catch (ApiRequestException $e) {
            $this->assertSame(400, $e->statusCode());
            $this->assertSame('MISSING_FIELD', $e->reason());
            $this->assertSame('Declined - The request is missing one or more fields', $e->getMessage());
            $this->assertSame('orderInformation.billTo.country', $e->details()[0]['field']);
        }
    }

    #[Test]
    public function capture_refund_reverse_and_void_hit_the_right_endpoints(): void
    {
        $ok = fn (string $status) => [$this->response(['id' => '2', 'status' => $status]), 201, []];
        $amount = ['orderInformation' => ['amountDetails' => ['totalAmount' => '10.00', 'currency' => 'USD']]];

        $capture = Mockery::mock(CaptureApi::class);
        $capture->shouldReceive('capturePayment')->once()
            ->with(Mockery::type(CapturePaymentRequest::class), 'auth-id')->andReturn($ok('PENDING'));
        $this->assertTrue($this->payments(CaptureApi::class, $capture)->capture('auth-id', $amount)->successful());

        $refund = Mockery::mock(RefundApi::class);
        $refund->shouldReceive('refundCapture')->once()
            ->with(Mockery::type(RefundCaptureRequest::class), 'capture-id')->andReturn($ok('PENDING'));
        $this->assertTrue($this->payments(RefundApi::class, $refund)->refund('capture-id', $amount)->successful());

        $reversal = Mockery::mock(ReversalApi::class);
        $reversal->shouldReceive('authReversal')->once()
            ->with('auth-id', Mockery::type(AuthReversalRequest::class))->andReturn($ok('REVERSED'));
        $this->assertTrue($this->payments(ReversalApi::class, $reversal)->reverse('auth-id', ['reversalInformation' => ['amountDetails' => ['totalAmount' => '10.00'], 'reason' => 'cancelled']])->successful());

        $void = Mockery::mock(VoidApi::class);
        $void->shouldReceive('voidPayment')->once()
            ->with(Mockery::type(VoidPaymentRequest::class), 'payment-id')->andReturn($ok('VOIDED'));
        $this->assertTrue($this->payments(VoidApi::class, $void)->void('payment-id')->successful());
    }

    #[Test]
    public function sdk_models_are_accepted_as_is(): void
    {
        $model = Model::make($this->order(), CreatePaymentRequest::class);

        $api = Mockery::mock(PaymentsApi::class);
        $api->shouldReceive('createPayment')->once()->with(Mockery::on(fn ($r) => $r === $model))
            ->andReturn([$this->response(['id' => '1', 'status' => 'AUTHORIZED']), 201, []]);

        $this->payments(PaymentsApi::class, $api)->create($model);
    }
}
