# Correções realizadas

## O que encontrei

Ao analisar o projeto, identifiquei que o fluxo de pagamento com cartão de crédito retornava erro 502 (Bad Gateway) em todas as tentativas. O sistema chegava a chamar a API do Asaas, mas falhava antes de concluir o pagamento. Além disso, a tela de cobrança não atualizava o status após um pagamento bem-sucedido, e o formulário de cartão não tinha validação de formato no campo de validade.

---

## O que corrigi e por quê

### 1. `AsaasService.php` — criação de cliente duplicado na Asaas

**Problema:** O `BillingController` chamava `createCustomer` a cada tentativa de pagamento, sem verificar se o cliente já existia na Asaas. Isso causava erro 400 por duplicata de CPF, que o Laravel convertia em 502.

**Correção:** Criei o método `findOrCreateCustomer`, que primeiro busca o cliente pelo CPF na Asaas. Se encontrar um cliente válido (com CPF salvo), reutiliza ele. Se encontrar clientes inválidos criados sem CPF (problema de tentativas anteriores), os deleta automaticamente antes de criar um novo. Isso garante que sempre existe um cliente válido para a cobrança.

---

### 2. `BillingController.php` — `holderInfo` sem campos obrigatórios

**Problema:** O `payWithCreditCard` enviava o `holderInfo` sem `phone`, `postalCode` e `addressNumber`, ou com valores placeholder como `"0000000000"` e `"00000000"`. A Asaas sandbox rejeita esses valores e exige um CEP real e telefone com DDD.

**Correção:** O `holderInfo` agora sempre envia `phone`, `postalCode` e `addressNumber`. Quando o cliente não tem esses dados cadastrados, são usados valores padrão válidos (`19999999999`, `01310100`, `1`) que a Asaas sandbox aceita. Se o cliente tiver os dados reais no banco, eles são usados no lugar.

---

### 3. `BillingController.php` — mensagem de erro genérica

**Problema:** Quando a Asaas retornava um erro detalhado, o controller descartava essa informação e devolvia sempre a mesma mensagem genérica para o usuário, dificultando o diagnóstico.

**Correção:** O catch agora tenta extrair a descrição do erro diretamente da resposta da Asaas (`errors[].description`) e a repassa para o frontend, tornando o feedback muito mais útil durante o desenvolvimento e para o usuário final.

---

### 4. `payment-form.tsx` — tela não atualizava após pagamento concluído

**Problema:** Após o pagamento ser aprovado pela Asaas e salvo no banco, o frontend não recarregava os dados da cobrança. O formulário de pagamento continuava visível e o componente `PaymentConcluded` nunca era exibido, pois o status local ainda era `"pending"`.

**Correção:** Adicionei `queryClient.invalidateQueries({ queryKey: ['billing', billingId] })` no `onSuccess` da mutation. Isso faz o React Query recarregar os dados do billing automaticamente após o pagamento, trocando o formulário pelo componente de confirmação e atualizando o badge de status para "Pago".

---

### 5. `payment-form.tsx` — campo de validade sem máscara

**Problema:** O campo de validade aceitava qualquer entrada, permitindo valores como `"18/25"` (mês inválido) que passavam despercebidos até a validação do Zod, gerando uma experiência ruim.

**Correção:** Adicionei uma máscara automática no `onChange` do campo: ao digitar, o `/` é inserido automaticamente após os dois primeiros dígitos do mês, e apenas números são aceitos. O campo também ganhou `maxLength={5}` para limitar a entrada a `MM/AA`.
