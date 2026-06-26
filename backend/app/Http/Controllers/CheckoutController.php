<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Services\AsaasService;

class CheckoutController
{
    protected $asaasService;

    public function __construct(AsaasService $asaasService)
    {
        $this->asaasService = $asaasService;
    }

    public function process(Request $request)
    {
        $request->validate([
            'name' => 'required|string',
            'cpfCnpj' => 'required|string',
            'billingType' => 'required|string',
            'value' => 'required|numeric',
        ]);

        $customer = $this->asaasService->createCustomer([
            'name' => $request->name,
            'cpfCnpj' => $request->cpfCnpj,
        ]);

        if (isset($customer['errors'])) {
            return response()->json(['error' => 'Erro ao criar cliente', 'details' => $customer['errors']], 400);
        }

        $payment = $this->asaasService->createPayment([
            'customer_id' => $customer['id'],
            'billingType' => $request->billingType,
            'value' => $request->value,
            'dueDate' => now()->addDays(3)->format('Y-m-d'),
        ]);

        return response()->json($payment);
    }
}
