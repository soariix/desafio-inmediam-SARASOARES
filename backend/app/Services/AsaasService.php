<?php

namespace App\Services;

use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class AsaasService
{
    protected string $token;
    protected string $baseUrl;

    public function __construct()
    {
        $this->token = config('services.asaas.key');
        $this->baseUrl = config('services.asaas.url');
    }

    public function findOrCreateCustomer(array $data): array
    {
        $cpf = preg_replace('/\D/', '', $data['cpfCnpj'] ?? '');

        Log::info('Asaas findOrCreateCustomer — buscando por CPF', ['cpf' => $cpf]);

        $response = Http::withHeaders(['access_token' => $this->token])
            ->acceptJson()
            ->get("{$this->baseUrl}/customers", ['cpfCnpj' => $cpf]);

        if ($response->ok()) {
            $found = $response->json('data');
            if (!empty($found)) {
                foreach ($found as $candidate) {
                    if (!empty($candidate['cpfCnpj'])) {
                        Log::info('Asaas findOrCreateCustomer — cliente válido encontrado', ['id' => $candidate['id']]);
                        return $candidate;
                    }

                    Log::warning('Asaas findOrCreateCustomer — cliente sem CPF, deletando', ['id' => $candidate['id']]);
                    Http::withHeaders(['access_token' => $this->token])
                        ->acceptJson()
                        ->delete("{$this->baseUrl}/customers/{$candidate['id']}");
                }
            }
        }

        Log::info('Asaas findOrCreateCustomer — criando novo cliente com CPF');
        return $this->createCustomer($data);
    }

    public function updateCustomer(string $customerId, array $data): array
    {
        $cpf = preg_replace('/\D/', '', $data['cpfCnpj'] ?? '');

        $payload = [
            'name'     => $data['name'] ?? null,
            'cpfCnpj'  => $cpf,
            'email'    => $data['email'] ?? null,
        ];

        Log::info('Asaas updateCustomer payload', [
            'url'     => "{$this->baseUrl}/customers/{$customerId}",
            'payload' => $payload,
        ]);

        $response = Http::withHeaders(['access_token' => $this->token])
            ->acceptJson()
            ->asJson()
            ->put("{$this->baseUrl}/customers/{$customerId}", $payload);

        if ($response->failed()) {
            Log::error('Asaas updateCustomer failed', [
                'status' => $response->status(),
                'body'   => $response->body(),
            ]);
            throw new RequestException($response);
        }

        return $response->json();
    }

    public function createCustomer(array $data): array
    {
        $cpf = preg_replace('/\D/', '', $data['cpfCnpj'] ?? '');

        $payload = [
            'name'     => $data['name'] ?? null,
            'cpfCnpj' => $cpf,
            'email'    => $data['email'] ?? null,
        ];

        Log::info('Asaas createCustomer payload', [
            'url'     => "{$this->baseUrl}/customers",
            'payload' => $payload,
        ]);

        $response = Http::withHeaders(['access_token' => $this->token])
            ->acceptJson()
            ->asJson()
            ->post("{$this->baseUrl}/customers", $payload);

        if ($response->failed()) {
            Log::error('Asaas createCustomer failed', [
                'status' => $response->status(),
                'body'   => $response->body(),
            ]);
            throw new RequestException($response);
        }

        return $response->json();
    }

    public function createPayment(array $data): array
    {
        $payload = [
            'customer'    => $data['customer_id'],
            'billingType' => $data['billingType'],
            'value'       => $data['value'],
            'dueDate'     => $data['dueDate'],
        ];

        Log::info('Asaas createPayment payload', [
            'url'     => "{$this->baseUrl}/payments",
            'payload' => $payload,
        ]);

        $response = Http::withHeaders(['access_token' => $this->token])
            ->acceptJson()
            ->asJson()
            ->post("{$this->baseUrl}/payments", $payload);

        if ($response->failed()) {
            Log::error('Asaas createPayment failed', [
                'status' => $response->status(),
                'body'   => $response->body(),
            ]);
            throw new RequestException($response);
        }

        return $response->json();
    }

    public function payWithCreditCard(string $paymentId, array $cardData, array $holderInfo): array
    {
        $payload = [
            'creditCard'           => $cardData,
            'creditCardHolderInfo' => $holderInfo,
        ];

        Log::info('Asaas payWithCreditCard payload', [
            'url'     => "{$this->baseUrl}/payments/{$paymentId}/payWithCreditCard",
            'payload' => $payload,
        ]);

        $response = Http::withHeaders(['access_token' => $this->token])
            ->acceptJson()
            ->asJson()
            ->post("{$this->baseUrl}/payments/{$paymentId}/payWithCreditCard", $payload);

        if ($response->failed()) {
            Log::error('Asaas payWithCreditCard failed', [
                'status' => $response->status(),
                'body'   => $response->body(),
            ]);
            throw new RequestException($response);
        }

        return $response->json();
    }
}
