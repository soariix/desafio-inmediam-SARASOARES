<?php

namespace App\Http\Controllers;

use App\Models\Billing;
use App\Models\CreditCard;
use App\Models\Payment;
use App\Services\AsaasService;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class BillingController
{
    public function __construct(protected AsaasService $asaasService) {}

    public function show(string $id): JsonResponse
    {
        $billing = Billing::with(['plan', 'payments.creditCard'])->find($id);

        if (!$billing) {
            return response()->json(['error' => 'Cobrança não encontrada'], 404);
        }

        return response()->json($billing);
    }

    public function pay(string $id, Request $request): JsonResponse
    {
        $billing = Billing::with('customer')->find($id);

        if (!$billing) {
            return response()->json(['error' => 'Cobrança não encontrada'], 404);
        }

        if ($billing->status === 'paid') {
            return response()->json(['error' => 'Esta cobrança já foi paga'], 409);
        }

        if (!$billing->customer) {
            return response()->json(['error' => 'Cliente não encontrado para esta cobrança'], 422);
        }

        if (empty($billing->customer->document)) {
            return response()->json(['error' => 'Documento do cliente não informado'], 422);
        }

        $validated = $request->validate([
            'card_number'      => ['required', 'string', 'regex:/^\d{13,19}$/'],
            'card_holder_name' => ['required', 'string', 'max:255'],
            'expiry_date'      => ['required', 'string', 'regex:/^(0[1-9]|1[0-2])\/\d{2}$/'],
            'cvv'              => ['required', 'string', 'regex:/^\d{3,4}$/'],
        ], [
            'card_number.regex'   => 'Número do cartão inválido.',
            'expiry_date.regex'   => 'Data de validade inválida. Use o formato MM/AA.',
            'cvv.regex'           => 'CVV inválido.',
        ]);

        try {
            $customer = $this->asaasService->findOrCreateCustomer([
                'name'     => $billing->customer->name,
                'email'    => $billing->customer->email,
                'cpfCnpj'  => $billing->customer->document,
            ]);

            $charge = $this->asaasService->createPayment([
                'customer_id' => $customer['id'],
                'billingType' => 'CREDIT_CARD',
                'value'       => $billing->amount,
                'dueDate'     => $billing->due_date,
            ]);

            [$expiryMonth, $expiryYear] = explode('/', $validated['expiry_date']);

            $holderInfo = [
                'name'          => $billing->customer->name,
                'email'         => $billing->customer->email,
                'cpfCnpj'       => $billing->customer->document,
                'phone'         => preg_replace('/\D/', '', $billing->customer->phone ?? '19999999999'),
                'postalCode'    => preg_replace('/\D/', '', $billing->customer->postal_code ?? '01310100'),
                'addressNumber' => $billing->customer->address_number ?? '1',
            ];

            $result = $this->asaasService->payWithCreditCard(
                $charge['id'],
                [
                    'holderName'  => $validated['card_holder_name'],
                    'number'      => $validated['card_number'],
                    'expiryMonth' => $expiryMonth,
                    'expiryYear'  => '20' . $expiryYear,
                    'ccv'         => $validated['cvv'],
                ],
                $holderInfo
            );

            return DB::transaction(function () use ($billing, $validated, $result) {
                $creditCard = CreditCard::create([
                    'customer_id'      => $billing->customer_id,
                    'card_holder_name' => $validated['card_holder_name'],
                    'card_last_four'   => $result['creditCard']['creditCardNumber']
                        ?? substr($validated['card_number'], -4),
                    'card_brand'       => $result['creditCard']['creditCardBrand'] ?? null,
                    'card_token'       => $result['creditCard']['creditCardToken'] ?? null,
                ]);

                $payment = Payment::create([
                    'billing_id'     => $billing->id,
                    'credit_card_id' => $creditCard->id,
                    'amount_paid'    => $billing->amount,
                    'status'         => $result['status'] ?? 'CONFIRMED',
                    'paid_at'        => now(),
                ]);

                $billing->status = 'paid';
                $billing->save();

                return response()->json($payment, 201);
            });
        } catch (RequestException $e) {
            $responseBody = null;
            if (method_exists($e, 'response') && $e->response) {
                $responseBody = $e->response->body();
            }

            Log::error('Falha ao processar pagamento na Asaas', [
                'billing_id' => $billing->id,
                'error'      => $e->getMessage(),
                'response'   => $responseBody,
            ]);

            $asaasErrors = null;
            if ($responseBody) {
                $decoded = json_decode($responseBody, true);
                if (!empty($decoded['errors'])) {
                    $asaasErrors = collect($decoded['errors'])->pluck('description')->implode(', ');
                }
            }

            return response()->json([
                'error' => $asaasErrors
                    ?? 'Não foi possível processar o pagamento. Tente novamente em alguns instantes.',
            ], 502);
        }
    }
}
