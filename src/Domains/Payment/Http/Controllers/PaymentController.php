<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Http\Controllers;

use Illuminate\Http\JsonResponse;
use RefactorCircus\BoxOffice\Domains\Payment\Http\Requests\CancelPaymentRequest;
use RefactorCircus\BoxOffice\Domains\Payment\Http\Requests\CapturePaymentRequest;
use RefactorCircus\BoxOffice\Domains\Payment\Http\Requests\ConfirmPaymentRequest;
use RefactorCircus\BoxOffice\Domains\Payment\Http\Requests\IndexPaymentEventsRequest;
use RefactorCircus\BoxOffice\Domains\Payment\Http\Requests\IndexPaymentsRequest;
use RefactorCircus\BoxOffice\Domains\Payment\Http\Requests\IndexRefundsRequest;
use RefactorCircus\BoxOffice\Domains\Payment\Http\Requests\ShowPaymentRequest;
use RefactorCircus\BoxOffice\Domains\Payment\Http\Requests\StorePaymentRequest;
use RefactorCircus\BoxOffice\Domains\Payment\Http\Requests\StorePaymentSessionRequest;
use RefactorCircus\BoxOffice\Domains\Payment\Http\Requests\StoreRefundRequest;
use RefactorCircus\BoxOffice\Domains\Payment\Models\PaymentModel;

final class PaymentController
{
    public function index(IndexPaymentsRequest $request): JsonResponse
    {
        return $request->persist();
    }

    public function store(StorePaymentRequest $request): JsonResponse
    {
        return $request->persist();
    }

    public function storeSession(StorePaymentSessionRequest $request): JsonResponse
    {
        return $request->persist();
    }

    public function show(ShowPaymentRequest $request, PaymentModel $payment): JsonResponse
    {
        return $request->persist();
    }

    public function confirm(ConfirmPaymentRequest $request, PaymentModel $payment): JsonResponse
    {
        return $request->persist();
    }

    public function events(IndexPaymentEventsRequest $request, PaymentModel $payment): JsonResponse
    {
        return $request->persist();
    }

    public function capture(CapturePaymentRequest $request, PaymentModel $payment): JsonResponse
    {
        return $request->persist();
    }

    public function cancel(CancelPaymentRequest $request, PaymentModel $payment): JsonResponse
    {
        return $request->persist();
    }

    public function refunds(IndexRefundsRequest $request, PaymentModel $payment): JsonResponse
    {
        return $request->persist();
    }

    public function refund(StoreRefundRequest $request, PaymentModel $payment): JsonResponse
    {
        return $request->persist();
    }
}
