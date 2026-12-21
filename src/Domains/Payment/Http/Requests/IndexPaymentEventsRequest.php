<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Http\Requests;

use Illuminate\Http\JsonResponse;
use RefactorCircus\BoxOffice\Domains\Payment\Actions\ListPaymentEventsAction;
use RefactorCircus\BoxOffice\Domains\Payment\Data\ListPaymentEventsData;
use RefactorCircus\BoxOffice\Domains\Payment\Resources\PaymentEventResource;

/**
 * `GET payments/{payment}/events`: the payment's timeline.
 */
final class IndexPaymentEventsRequest extends PaymentRouteRequest
{
    public function authorize(): bool
    {
        return parent::authorize() && $this->allows('view', $this->payment());
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ListPaymentEventsData::rules();
    }

    public function persist(): JsonResponse
    {
        $events = app(ListPaymentEventsAction::class)->execute($this->payment(), ListPaymentEventsData::fromValidated($this->validated()));

        return PaymentEventResource::collection($events)->response();
    }
}
